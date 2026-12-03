<?php

namespace App;

use App\Http\Requests\SaveRegistroPersonalRequest;
use App\Models\Persona;
use App\Models\PersonalFormacion;
use App\Models\User;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class RegistroPersonal
{
    public function save(SaveRegistroPersonalRequest $request, ?int $id_personal = null): PersonalFormacion
    {
        try {
            $personal = DB::transaction(function () use ($request, $id_personal): PersonalFormacion {
                $data = $request->validated();
                $personal = $id_personal ? PersonalFormacion::query()->whereHas('persona')->lockForUpdate()->findOrFail($id_personal) : new PersonalFormacion;
                $beforeStart = $personal->fecha_ingreso?->format('Y-m-d');
                $beforeEnd = $personal->fecha_termino?->format('Y-m-d');
                $beforePromotion = $personal->id_promocion;
                Promociones::validateParticipation($personal, ! empty($data['id_promocion']) ? (int) $data['id_promocion'] : null, (int) $data['id_carrera'], $data['fecha_ingreso'], $data['fecha_termino'], $data['motivo_periodo'] ?? null);
                $account = ! empty($data['id_usuario']) ? User::query()->lockForUpdate()->findOrFail($data['id_usuario']) : null;
                $personId = $personal->id_persona ?? ($data['id_persona'] ?? null);
                $persona = $personId ? Persona::query()->lockForUpdate()->findOrFail($personId) : new Persona;
                if (! $id_personal && $persona->exists && ($persona->participaciones()->withTrashed()->exists() || $persona->asesor()->withTrashed()->exists())) {
                    throw ValidationException::withMessages(['id_persona' => 'Esta persona ya tiene un perfil. Abre su participación existente para editarla.']);
                }
                if ($account && ($account->id_persona !== null && $account->id_persona !== $persona->id_persona
                    || ($persona->exists && $persona->usuario()->whereKeyNot($account->id)->exists()))) {
                    throw ValidationException::withMessages(['id_usuario' => 'La cuenta o la persona ya tiene otro vínculo. Revisa Usuarios y permisos.']);
                }
                foreach (SaveRegistroPersonalRequest::REFERENCES as $key => $table) {
                    if (! empty($data[$key])) {
                        $reference = Catalogo::query($table)->where($key, $data[$key])->lockForUpdate()->first();
                        if (! $reference || ($key === 'id_localidad' && (int) $reference->id_municipio !== (int) ($data['id_municipio'] ?? 0))) {
                            throw ValidationException::withMessages([$key => 'Esta opción ya no está disponible o no corresponde al municipio.']);
                        }
                    }
                }
                $persona->fill($request->safe()->only(SaveRegistroPersonalRequest::PERSONA_FIELDS))->save();
                $personal->fill($request->safe()->only(['id_tipo_personal', 'fecha_ingreso', 'fecha_termino', 'edad_constancia', 'id_promocion', 'motivo_periodo']));
                $personal->id_persona = $persona->id_persona;
                if (! $personal->exists) {
                    $personal->estado = 'En formacion';
                }
                $personal->save();
                Promociones::recordPeriod($personal, $beforeStart, $beforeEnd, $beforePromotion, $request->user()->id);
                $academic = DB::table('datos_academicos')->where('id_personal', $personal->id_personal)->lockForUpdate()->first();
                if ($academic?->deleted_at) {
                    throw ValidationException::withMessages(['id_institucion' => 'Existe información académica archivada; requiere revisión antes de sustituirla.']);
                }
                $academicValues = [...$request->safe()->only(SaveRegistroPersonalRequest::ACADEMIC_FIELDS), 'updated_at' => now()];
                if ($academic) {
                    DB::table('datos_academicos')->where('id_dat_academico', $academic->id_dat_academico)->update($academicValues);
                } else {
                    DB::table('datos_academicos')->insert([...$academicValues, 'id_personal' => $personal->id_personal, 'created_at' => now()]);
                }
                $latest = DB::table('adscripciones_personal')->where('id_personal', $personal->id_personal)->whereNull('deleted_at')
                    ->orderByDesc('fecha_inicio')->orderByDesc('id_adscripcion')->lockForUpdate()->first();
                if (($latest?->id_adscripcion ?? 0) !== (int) ($data['id_adscripcion'] ?? 0)) {
                    throw ValidationException::withMessages(['id_adscripcion' => 'El historial cambió mientras editabas. Vuelve a abrir el registro.']);
                }
                $history = DB::table('adscripciones_personal')->where('id_personal', $personal->id_personal)->whereNull('deleted_at')
                    ->when($latest, fn (Builder $query): Builder => $query->where('id_adscripcion', '!=', $latest->id_adscripcion));
                if ((clone $history)->where('fecha_inicio', '<=', $data['fecha_fin_adscripcion'])
                    ->where(fn (Builder $query): Builder => $query->whereNull('fecha_fin')->orWhere('fecha_fin', '>=', $data['fecha_inicio_adscripcion']))->exists()) {
                    throw ValidationException::withMessages(['fecha_inicio_adscripcion' => 'Las fechas se superponen con una adscripción anterior.']);
                }
                if ($history->where(fn (Builder $query): Builder => $query->where('fecha_inicio', '<', $data['fecha_ingreso'])->orWhere('fecha_fin', '>', $data['fecha_termino']))->exists()) {
                    throw ValidationException::withMessages(['fecha_ingreso' => 'El periodo debe incluir las adscripciones históricas.']);
                }
                if ($latest && (int) $latest->id_unidad !== (int) $data['id_unidad']) {
                    throw ValidationException::withMessages(['id_unidad' => 'Para un cambio de unidad, cierra la adscripción y registra el traslado desde el historial.']);
                }
                $adscriptionValues = [...$request->safe()->only(SaveRegistroPersonalRequest::ADSCRIPTION_FIELDS),
                    'fecha_inicio' => $data['fecha_inicio_adscripcion'], 'fecha_fin' => $data['fecha_fin_adscripcion'], 'updated_at' => now()];
                if ($latest) {
                    DB::table('adscripciones_personal')->where('id_adscripcion', $latest->id_adscripcion)->update($adscriptionValues);
                } else {
                    DB::table('adscripciones_personal')->insert([...$adscriptionValues, 'id_personal' => $personal->id_personal, 'created_at' => now()]);
                }
                if ($account && $account->id_persona === null) {
                    $account->id_persona = $persona->id_persona;
                    $account->save();
                }

                return $personal;
            }, 3);
        } catch (UniqueConstraintViolationException $exception) {
            throw ValidationException::withMessages(['curp' => 'El registro ya existe. Revisa la CURP y la participación antes de volver a guardar.']);
        }

        return $personal;
    }
}
