<?php

use App\Models\PersonalFormacion;
use App\Models\Rol;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->withoutVite();
    $this->travelTo(now()->setDate(2026, 12, 1)->setTime(12, 0));
    $this->admin = User::factory()->has(Rol::factory()->state(['codigo' => 'administrador']), 'roles')->create();
});

function reportPromotion(string $name): int
{
    return DB::table('promociones')->insertGetId(['nombre' => $name, 'fecha_inicio' => '2026-08-01', 'fecha_fin' => '2027-07-31', 'estado' => 'En curso']);
}

function reportRequest(object $test, array $filters = []): mixed
{
    return $test->actingAs($test->admin)->get(route('administrador.dashboard', $filters + ['promocion' => 'todas', 'desde' => '2026-11-01', 'hasta' => '2026-11-30']));
}

test('empty report has zero counts and no misleading percentage and is administrator only', function () {
    reportRequest($this)->assertOk()->assertInertia(fn (Assert $p) => $p->component('dashboard')
        ->where('informe.personal.total', 0)->where('informe.productividad.porcentaje', null)
        ->where('informe.academico.sin_entrega', 0)->has('informe.expedientes.cobertura', 10));
    $trainee = User::factory()->has(Rol::factory()->state(['codigo' => 'pasante']), 'roles')->create();
    $this->actingAs($trainee)->get(route('administrador.dashboard'))->assertForbidden();
    $this->post(route('logout'));
    $this->get(route('administrador.dashboard'))->assertRedirect(route('login'));
});

test('promotion snapshot excludes archived people and never multiplies counts by files or versions', function () {
    $promotion = reportPromotion('Primera');
    $other = reportPromotion('Segunda');
    $person = PersonalFormacion::factory()->create(['id_promocion' => $promotion, 'fecha_ingreso' => '2026-08-01']);
    PersonalFormacion::factory()->create(['id_promocion' => $promotion, 'fecha_ingreso' => '2027-01-01']);
    PersonalFormacion::factory()->create(['id_promocion' => $other]);
    $archived = PersonalFormacion::factory()->create(['id_promocion' => $promotion]);
    $archived->persona->delete();
    $file = DB::table('documentos_expediente')->insertGetId(['id_personal' => $person->id_personal, 'id_tipo_expediente' => 1]);
    foreach ([null, null, now()] as $deleted) {
        DB::table('archivos_expediente')->insert(['id_documento_expediente' => $file, 'user_id' => $this->admin->id,
            'nombre_archivo' => 'ejemplo.pdf', 'ruta_archivo' => 'prueba', 'mime' => 'application/pdf', 'tamano' => 100, 'deleted_at' => $deleted]);
    }
    $type = DB::table('tipos_documentos')->insertGetId(['nombre' => 'Informe']);
    $document = ['id_personal' => $person->id_personal, 'id_tipo_documento' => $type, 'nombre_archivo' => 'informe.pdf', 'ruta_archivo' => 'prueba', 'version' => 1, 'estado' => 'Por corregir'];
    $first = DB::table('documentos_investigacion')->insertGetId($document);
    DB::table('documentos_investigacion')->insert([...$document, 'id_documento_anterior' => $first, 'version' => 2, 'estado' => 'Aprobado']);
    reportRequest($this, ['promocion' => $promotion])->assertInertia(fn (Assert $p) => $p
        ->where('informe.personal.total', 2)->where('informe.personal.activo', 1)
        ->where('informe.expedientes.con_archivos', 1)->where('informe.expedientes.sin_archivos', 1)
        ->where('informe.expedientes.cobertura.0.value', 1)
        ->where('informe.academico.total', 1)->where('informe.academico.sin_entrega', 1)
        ->where('informe.academico.estados.0.label', 'Aprobado'));
    $this->get(route('administrador.dashboard'))->assertInertia(fn (Assert $p) => $p->where('informe.personal.total', 2));
});

test('productivity counts captures rather than heterogeneous quantities and fills empty weeks', function () {
    $person = PersonalFormacion::factory()->create(['fecha_ingreso' => '2026-08-01']);
    PersonalFormacion::factory()->create(['fecha_ingreso' => '2026-08-01']);
    PersonalFormacion::factory()->create(['fecha_ingreso' => '2027-01-01']);
    $type = DB::table('tipos_consultas')->insertGetId(['nombre' => 'Actividad']);
    foreach ([['2026-11-02', 500, null], ['2026-11-03', 20, null], ['2026-10-31', 1000, null], ['2026-11-04', 10, now()]] as [$date, $quantity, $deleted]) {
        DB::table('productividad')->insert(['id_personal' => $person->id_personal, 'id_tipo_consulta' => $type,
            'fecha_actividad' => $date, 'fecha_registro' => now(), 'num_actividades' => $quantity, 'deleted_at' => $deleted]);
    }
    reportRequest($this)->assertInertia(fn (Assert $p) => $p->where('informe.productividad.registros', 2)
        ->where('informe.productividad.personas', 1)->where('informe.productividad.base', 2)
        ->where('informe.productividad.porcentaje', fn ($v) => (float) $v === 50.0)
        ->where('informe.productividad.semanas.0.value', 0)->where('informe.productividad.semanas.1.value', 2)
        ->where('informe.productividad.actividades.0.reportada', fn ($v) => (int) $v === 520)
        ->where('informe.productividad.actividades.0.validada', fn ($v) => (int) $v === 0));
});

test('correspondence counts each shared document once and separates institutional scope', function () {
    $promotion = reportPromotion('Seleccionada');
    $people = PersonalFormacion::factory()->count(2)->create(['id_promocion' => $promotion]);
    $type = DB::table('tipos_correspondencia')->insertGetId(['nombre' => 'Oficio']);
    $payload = ['id_tipo_correspondencia' => $type, 'direccion' => 'Recibida', 'asunto' => 'Prueba', 'remitente' => 'Prueba',
        'fecha_documento' => '2026-11-01', 'fecha_movimiento' => '2026-11-02', 'responsable_id' => $this->admin->id, 'creado_por' => $this->admin->id,
        'estado' => 'En seguimiento', 'requiere_respuesta' => true, 'fecha_limite' => '2026-11-20'];
    $mail = DB::table('correspondencia')->insertGetId($payload);
    foreach ($people as $person) {
        DB::table('destinatarios_correspondencia')->insert(['id_correspondencia' => $mail, 'id_personal' => $person->id_personal]);
    }
    DB::table('correspondencia')->insert($payload);
    reportRequest($this, ['promocion' => $promotion])->assertInertia(fn (Assert $p) => $p
        ->where('informe.correspondencia.total', 1)->where('informe.correspondencia.vencidos', 1)
        ->where('informe.institucional.oficios', 2)->where('informe.institucional.sin_destinatarios', 1));
});

test('invalid reporting dates and unavailable promotions are rejected', function () {
    reportRequest($this, ['desde' => '2026-12-01', 'hasta' => '2026-11-01'])->assertSessionHasErrors('desde');
    reportRequest($this, ['desde' => '2024-01-01'])->assertSessionHasErrors('desde');
    reportRequest($this, ['hasta' => '2030-01-01'])->assertSessionHasErrors('hasta');
    reportRequest($this, ['promocion' => '999999'])->assertSessionHasErrors('promocion');
});

test('calendar returns to the reports preserving the date range', function () {
    $promotion = reportPromotion('Calendario');
    $this->actingAs($this->admin)->post(route('promociones.select'), [
        'promocion' => (string) $promotion, 'destino' => 'administrador.dashboard', 'desde' => '2026-11-01', 'hasta' => '2026-11-15',
    ])->assertSessionHasNoErrors()->assertRedirect(route('administrador.dashboard', ['desde' => '2026-11-01', 'hasta' => '2026-11-15']));
    $this->get(route('administrador.dashboard'))->assertInertia(fn (Assert $p) => $p->where('informe.promocion', 'Calendario'));
});
