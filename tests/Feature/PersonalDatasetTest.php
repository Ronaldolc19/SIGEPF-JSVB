<?php

use App\Models\Rol;
use App\Models\User;
use App\PersonalDataset;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Inertia\Testing\AssertableInertia as Assert;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

function datasetRegistrationPayload(): array
{
    $entity = DB::table('entidades_federativas')->insertGetId(['nombre' => 'Entidad prueba']);
    $municipality = DB::table('municipios')->insertGetId(['nom_mun' => 'Municipio prueba', 'id_entidad_federativa' => $entity]);
    $locality = DB::table('localidades')->insertGetId(['nom_loc' => 'Localidad prueba', 'id_municipio' => $municipality]);
    $unit = DB::table('unidades_medicas')->insertGetId([
        'id_localidad' => $locality,
        'id_jurisdiccion' => DB::table('jurisdicciones')->insertGetId(['nombre' => 'Jurisdicción prueba']),
        'id_tipo_unidad' => DB::table('tipo_unidades')->insertGetId(['nombre' => 'Tipo prueba']),
        'id_tipologia' => DB::table('tipologias_unidades')->insertGetId(['nombre' => 'Tipología prueba']),
        'id_institucion_salud' => DB::table('instituciones_salud')->insertGetId(['nombre' => 'Salud prueba']),
        'clave_clues' => 'TEST0001', 'nom_unidad' => 'Unidad prueba', 'domicilio' => 'Prueba', 'cp' => '00000', 'horario' => '08:00',
    ]);
    $data = ['nombre' => 'Persona ficticia', 'ap' => 'Prueba', 'curp' => 'XXXX000101MXXXXX00', 'edad_constancia' => 24, 'correo' => 'pasante@example.test',
        'id_entidad_federativa' => $entity, 'id_unidad' => $unit,
        'fecha_ingreso' => '2026-08-01', 'fecha_termino' => '2027-07-31',
        'fecha_inicio_adscripcion' => '2026-08-01', 'fecha_fin_adscripcion' => '2027-07-31', 'numero_campo_clinico' => '507'];
    foreach (['id_genero' => 'generos', 'id_nacionalidad' => 'nacionalidades', 'id_tipo_personal' => 'tipos_personal', 'id_institucion' => 'instituciones', 'id_carrera' => 'carreras', 'id_vertiente' => 'vertientes', 'id_tipo_campo_clinico' => 'tipos_campos_clinicos', 'id_fuente_financiamiento_beca' => 'fuentes_financiamiento_beca'] as $key => $table) {
        $data[$key] = DB::table($table)->insertGetId(['nombre' => 'Prueba']);
    }
    $data['id_programa'] = DB::table('programas')->insertGetId(['nombre' => 'Programa prueba', 'clave_programa' => 'TEST']);
    $data['id_promocion'] = DB::table('promociones')->insertGetId(['nombre' => 'Agosto 2026', 'fecha_inicio' => '2026-08-01', 'fecha_fin' => '2027-07-31', 'estado' => 'En curso', 'permite_inscripciones' => true]);
    DB::table('promocion_carrera')->insert(['id_promocion' => $data['id_promocion'], 'id_carrera' => $data['id_carrera']]);

    return $data;
}

beforeEach(function () {
    $this->withoutVite();
    $this->data = datasetRegistrationPayload();
    Rol::factory()->state(['codigo' => 'pasante'])->create();
    $this->admin = User::factory()->has(Rol::factory()->state(['codigo' => 'administrador']), 'roles')->create();
});

function datasetFile(array $rows, ?Closure $change = null): UploadedFile
{
    $dataset = new PersonalDataset;
    $book = $dataset->template();
    $sheet = $book->getSheetByName('Personal');
    $choices = $dataset->choices();
    foreach ($rows as $index => $row) {
        foreach (PersonalDataset::HEADERS as $column => $field) {
            $value = $row[$field] ?? null;
            if (isset($choices[$field]) && $value !== null) {
                $value = array_search((int) $value, $choices[$field], true);
            }
            if ($value !== null) {
                $sheet->setCellValueExplicit([$column + 1, $index + 2], (string) $value, DataType::TYPE_STRING);
            }
        }
    }
    if ($change) {
        $change($book);
    }
    ob_start();
    try {
        (new Xlsx($book))->save('php://output');
        $contents = ob_get_contents();
    } finally {
        ob_end_clean();
        $book->disconnectWorksheets();
    }

    return UploadedFile::fake()->createWithContent('personal.xlsx', $contents);
}

function datasetToken($response): string
{
    $token = '';
    $response->assertInertia(function (Assert $page) use (&$token): void {
        $page->where('rowErrors', [])->where('preview.token', function ($value) use (&$token): bool {
            $token = $value;

            return is_string($value);
        });
    });

    return $token;
}

test('minimal template creates pending accounts without incomplete operational records', function () {
    $this->actingAs($this->admin)->get(route('personal.dataset'))->assertOk();
    $this->get(route('personal.dataset.template'))->assertOk()->assertDownload('SIGEPF_personal_formacion.xlsx');
    $second = array_replace($this->data, ['nombre' => 'Segunda persona', 'curp' => 'YYYY000101MXXXXX00', 'correo' => 'segundo@example.test']);
    $response = $this->post(route('personal.dataset.preview'), ['archivo' => datasetFile([$this->data, $second])]);
    $token = datasetToken($response);
    $this->assertDatabaseCount('personas', 0);
    $this->post(route('personal.dataset.confirm'), ['token' => $token])->assertSessionHasNoErrors()->assertRedirect();
    foreach (['personas', 'personal_formacion', 'datos_academicos', 'adscripciones_personal', 'historial_periodos_personal'] as $table) {
        $this->assertDatabaseCount($table, 0);
    }
    $this->assertDatabaseCount('users', 3);
    $this->assertDatabaseCount('prealtas_personal', 2);
    expect(User::where('email', $this->data['correo'])->first()->hasRole('pasante'))->toBeTrue();
    $this->post(route('personal.dataset.confirm'), ['token' => $token])->assertSessionHasErrors('token');
    $this->assertDatabaseCount('personas', 0);
});

test('invalid duplicate and mismatched catalog rows cannot be confirmed', function () {
    $this->actingAs($this->admin)->post(route('personal.dataset.preview'), ['archivo' => datasetFile([$this->data, $this->data])])
        ->assertInertia(fn (Assert $p) => $p->where('preview.token', null)->where('rowErrors.0.fila', 3)->where('rowErrors.0.campo', 'curp'));
    $invalid = array_replace($this->data, ['curp' => 'invalid', 'fecha_termino' => '2020-01-01']);
    $this->post(route('personal.dataset.preview'), ['archivo' => datasetFile([$invalid])])->assertInertia(fn (Assert $p) => $p->where('preview.token', null)->has('rowErrors'));
    $this->assertDatabaseCount('personas', 0);
});

test('confirmation revalidates and rolls back earlier rows when a later row changed', function () {
    $second = array_replace($this->data, ['curp' => 'YYYY000101MXXXXX00', 'correo' => 'segundo@example.test']);
    $token = datasetToken($this->actingAs($this->admin)->post(route('personal.dataset.preview'), ['archivo' => datasetFile([$this->data, $second])]));
    $this->post(route('personal.store'), $second)->assertSessionHasNoErrors();
    $this->post(route('personal.dataset.confirm'), ['token' => $token])->assertSessionHasErrors('token');
    $this->assertDatabaseCount('personas', 1);
    $this->assertDatabaseMissing('personas', ['curp' => $this->data['curp']]);
});

test('dataset access and confirmation tokens are restricted to their administrator', function () {
    $token = datasetToken($this->actingAs($this->admin)->post(route('personal.dataset.preview'), ['archivo' => datasetFile([$this->data])]));
    $other = User::factory()->create();
    $other->roles()->attach($this->admin->roles()->first());
    $this->actingAs($other)->post(route('personal.dataset.confirm'), ['token' => $token])->assertSessionHasErrors('token');
    $trainee = User::factory()->create();
    $trainee->roles()->attach(Rol::where('codigo', 'pasante')->first());
    $this->actingAs($trainee)->get(route('personal.dataset'))->assertForbidden();
    $this->get(route('personal.dataset.template'))->assertForbidden();
    $this->post(route('personal.dataset.preview'), [])->assertForbidden();
    $this->post(route('personal.dataset.confirm'), ['token' => $token])->assertForbidden();
    $this->assertDatabaseCount('personas', 0);
});

test('altered headers formulas foreign workbooks and empty datasets are rejected', function () {
    $this->actingAs($this->admin);
    foreach ([
        fn ($book) => $book->getSheetByName('Personal')->setCellValue('A1', 'otra_cabecera'),
        fn ($book) => $book->getSheetByName('Personal')->setCellValue('B2', '=1+1'),
        fn ($book) => $book->getProperties()->setCustomProperty('sigepf_template', 'otra'),
        fn ($book) => $book->getSheetByName('Personal')->setCellValue('A202', 'fuera del limite'),
    ] as $change) {
        $this->post(route('personal.dataset.preview'), ['archivo' => datasetFile([$this->data], $change)])->assertSessionHasErrors('archivo');
    }
    $this->post(route('personal.dataset.preview'), ['archivo' => datasetFile([])])->assertSessionHasErrors('archivo');
    $this->assertDatabaseCount('personas', 0);
});

function importPendingTrainee($test): User
{
    $token = datasetToken($test->actingAs($test->admin)->post(route('personal.dataset.preview'), ['archivo' => datasetFile([$test->data])]));
    $test->post(route('personal.dataset.confirm'), ['token' => $token])->assertSessionHasNoErrors();

    return User::where('email', $test->data['correo'])->firstOrFail();
}

test('trainee completes only their own prealta using all constancia sections', function () {
    $trainee = importPendingTrainee($this);
    $this->actingAs($trainee)->get(route('dashboard'))->assertRedirect(route('mi-registro.create'));
    $this->get(route('mi-registro.create'))->assertInertia(fn (Assert $p) => $p
        ->component('registro-personal')->where('selfRegistration', true)
        ->where('initial.correo', $trainee->email)->where('pendingRegistration', true));
    $this->getJson(route('mi-registro.options', 'generos'))->assertOk()->assertJsonCount(1, 'options');
    $this->getJson(route('mi-registro.options', 'roles'))->assertNotFound();
    $this->getJson(route('mi-registro.unidad', $this->data['id_unidad']))->assertOk();
    $this->post(route('mi-registro.store'), [])->assertSessionHasErrors(['edad_constancia', 'id_unidad']);
    $this->assertDatabaseCount('personal_formacion', 0);
    $this->post(route('mi-registro.store'), [...$this->data, 'id_usuario' => $this->admin->id])->assertSessionHasErrors('id_usuario');
    $this->post(route('mi-registro.store'), [...$this->data, 'id_persona' => 999])->assertSessionHasErrors('id_persona');
    $this->post(route('mi-registro.store'), [...$this->data, 'correo' => 'intruso@example.test', 'curp' => 'YYYY000101MXXXXX00', 'id_carrera' => 999, 'id_promocion' => 999])
        ->assertSessionHasNoErrors()->assertRedirect(route('pasante.dashboard'));
    foreach (['personas', 'personal_formacion', 'datos_academicos', 'adscripciones_personal'] as $table) {
        $this->assertDatabaseCount($table, 1);
    }
    expect($trainee->fresh()->id_persona)->not->toBeNull();
    $this->assertDatabaseHas('personas', ['id_persona' => $trainee->fresh()->id_persona, 'correo' => $trainee->email, 'curp' => $this->data['curp']]);
    $this->assertDatabaseHas('datos_academicos', ['id_carrera' => $this->data['id_carrera']]);
    expect(DB::table('prealtas_personal')->where('user_id', $trainee->id)->value('completado_at'))->not->toBeNull();
    $this->post(route('mi-registro.store'), $this->data)->assertNotFound();
    $this->assertDatabaseCount('personal_formacion', 1);
});

test('self registration and account setup do not grant access to other users', function () {
    $trainee = importPendingTrainee($this);
    $url = $this->postJson(route('personal.dataset.access', $trainee))->assertOk()->json('url');
    parse_str(parse_url($url, PHP_URL_QUERY), $query);
    $token = basename(parse_url($url, PHP_URL_PATH));
    expect($query['email'])->toBe($trainee->email);
    expect(Password::broker()->tokenExists($trainee, $token))->toBeTrue();
    $this->postJson(route('personal.dataset.access', $this->admin))->assertNotFound();
    $this->get(route('mi-registro.create'))->assertForbidden();
    $outsider = User::factory()->create();
    $outsider->roles()->attach(Rol::where('codigo', 'pasante')->first());
    $this->actingAs($outsider)->get(route('mi-registro.create'))->assertNotFound();
    $this->post(route('mi-registro.store'), $this->data)->assertNotFound();
    $this->getJson(route('mi-registro.options', 'generos'))->assertNotFound();
    $this->postJson(route('personal.dataset.access', $trainee))->assertForbidden();
    $this->actingAs($trainee)->post(route('personal.store'), $this->data)->assertForbidden();
    $this->postJson(route('catalogos.store', 'generos'), ['nombre' => 'Intruso'])->assertForbidden();
    $this->post(route('logout'));
    $this->post(route('password.store'), ['token' => $token, 'email' => $trainee->email,
        'password' => 'SecurePassword123!', 'password_confirmation' => 'SecurePassword123!'])->assertSessionHasNoErrors()->assertRedirect(route('login'));
    expect(Hash::check('SecurePassword123!', $trainee->fresh()->password))->toBeTrue();
    expect(Password::broker()->tokenExists($trainee, $token))->toBeFalse();
    $this->get(route('mi-registro.create'))->assertRedirect(route('login'));
});

test('existing accounts duplicate emails and careers outside the promotion are rejected', function () {
    $this->actingAs($this->admin);
    $second = [...$this->data, 'curp' => 'YYYY000101MXXXXX00'];
    $this->post(route('personal.dataset.preview'), ['archivo' => datasetFile([$this->data, $second])])
        ->assertInertia(fn (Assert $p) => $p->where('preview.token', null)->where('rowErrors.0.campo', 'correo'));
    User::factory()->create(['email' => $this->data['correo']]);
    $this->post(route('personal.dataset.preview'), ['archivo' => datasetFile([$this->data])])
        ->assertInertia(fn (Assert $p) => $p->where('preview.token', null)->where('rowErrors.0.campo', 'correo'));
    DB::table('promocion_carrera')->delete();
    $this->post(route('personal.dataset.preview'), ['archivo' => datasetFile([[...$this->data, 'correo' => 'otro@example.test']])])
        ->assertInertia(fn (Assert $p) => $p->where('preview.token', null)->where('rowErrors.0.campo', 'id_carrera'));
    $this->assertDatabaseCount('prealtas_personal', 0);
});
