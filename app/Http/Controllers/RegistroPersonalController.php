<?php

namespace App\Http\Controllers;

use App\Http\Requests\SaveRegistroPersonalRequest;
use App\Models\Persona;
use App\Models\PersonalFormacion;
use App\Models\User;
use App\Promociones;
use App\RegistroPersonal;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class RegistroPersonalController extends Controller
{
    public function __construct(private RegistroPersonal $registration) {}

    public function create(Request $request): Response|RedirectResponse
    {
        $data = $request->validate([
            'persona' => ['nullable', 'integer', Rule::exists('personas', 'id_persona')->whereNull('deleted_at')],
            'usuario' => ['nullable', 'integer', Rule::exists('users', 'id')],
            'promocion' => ['nullable', 'integer', Rule::exists('promociones', 'id_promocion')->whereNull('deleted_at')->where('permite_inscripciones', true)->where('estado', '!=', 'Cerrada')],
        ]);
        $account = ! empty($data['usuario']) ? User::findOrFail($data['usuario']) : null;
        if ($account) {
            abort_unless($request->user()->can('acceso.editar'), 403);
        }
        $personId = $data['persona'] ?? $account?->id_persona;
        $persona = $personId ? Persona::findOrFail($personId) : null;
        if ($persona && $existing = $persona->participaciones()->latest('id_personal')->first()) {
            return to_route('personal.registro.edit', $existing->id_personal);
        }

        return Inertia::render('registro-personal', [
            'promociones' => Promociones::options(),
            'initial' => $persona ? [...$persona->only(SaveRegistroPersonalRequest::PERSONA_FIELDS), 'id_persona' => $persona->id_persona,
                'id_municipio' => DB::table('localidades')->where('id_localidad', $persona->id_localidad)->value('id_municipio')] : [],
            'account' => $account?->only(['id', 'name', 'email']),
            'personalId' => null,
            'selectedPromotion' => $data['promocion'] ?? null,
        ]);
    }

    public function edit(int $id_personal): Response
    {
        $personal = PersonalFormacion::query()->whereHas('persona')->with('persona')->findOrFail($id_personal);
        $academic = DB::table('datos_academicos')->where('id_personal', $id_personal)->whereNull('deleted_at')->first();
        $adscripcion = DB::table('adscripciones_personal')->where('id_personal', $id_personal)->whereNull('deleted_at')->orderByDesc('fecha_inicio')->orderByDesc('id_adscripcion')->first();

        return Inertia::render('registro-personal', [
            'promociones' => Promociones::options($personal->id_promocion, ! $personal->id_promocion),
            'personalId' => $id_personal, 'account' => null,
            'initial' => [
                ...$personal->persona->only(SaveRegistroPersonalRequest::PERSONA_FIELDS),
                ...$personal->only(['id_tipo_personal', 'fecha_ingreso', 'fecha_termino', 'edad_constancia', 'id_promocion', 'motivo_periodo']),
                ...array_intersect_key((array) $academic, array_flip(SaveRegistroPersonalRequest::ACADEMIC_FIELDS)),
                ...array_intersect_key((array) $adscripcion, array_flip(SaveRegistroPersonalRequest::ADSCRIPTION_FIELDS)),
                'id_municipio' => DB::table('localidades')->where('id_localidad', $personal->persona->id_localidad)->value('id_municipio'),
                'id_adscripcion' => $adscripcion?->id_adscripcion,
                'fecha_ingreso' => $personal->fecha_ingreso?->format('Y-m-d'),
                'fecha_termino' => $personal->fecha_termino?->format('Y-m-d'),
                'fecha_nacimiento' => $personal->persona->fecha_nacimiento?->format('Y-m-d'),
                'fecha_inicio_adscripcion' => $adscripcion?->fecha_inicio,
                'fecha_fin_adscripcion' => $adscripcion?->fecha_fin,
            ],
        ]);
    }

    public function store(SaveRegistroPersonalRequest $request): RedirectResponse
    {
        $personal = $this->registration->save($request);

        return to_route('personal.show', $personal->id_personal)->with('status', 'Registro completo guardado.');
    }

    public function update(SaveRegistroPersonalRequest $request, int $id_personal): RedirectResponse
    {
        $personal = $this->registration->save($request, $id_personal);

        return to_route('personal.show', $personal->id_personal)->with('status', 'Registro completo guardado.');
    }

    public function unidad(int $id_unidad): JsonResponse
    {
        $unit = DB::table('unidades_medicas as u')->where('u.id_unidad', $id_unidad)->whereNull('u.deleted_at')
            ->leftJoin('localidades as l', 'l.id_localidad', '=', 'u.id_localidad')
            ->leftJoin('municipios as m', 'm.id_municipio', '=', 'l.id_municipio')
            ->leftJoin('entidades_federativas as e', 'e.id_entidad_federativa', '=', 'm.id_entidad_federativa')
            ->leftJoin('instituciones_salud as s', 's.id_institucion_salud', '=', 'u.id_institucion_salud')
            ->leftJoin('jurisdicciones as j', 'j.id_jurisdiccion', '=', 'u.id_jurisdiccion')
            ->leftJoin('tipo_unidades as t', 't.id_tipo_unidad', '=', 'u.id_tipo_unidad')
            ->select('u.id_unidad', 'u.nom_unidad', 'u.clave_clues', 'l.nom_loc as localidad', 'm.nom_mun as municipio',
                'e.nombre as entidad', 's.nombre as institucion_salud', 'j.nombre as jurisdiccion', 't.nombre as tipo_unidad')->first();
        abort_unless($unit, 404);

        return response()->json($unit);
    }
}
