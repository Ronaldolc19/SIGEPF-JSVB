<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('incidents', function (Blueprint $table) {
            Schema::table('correspondencia', function (Blueprint $table): void {
                $table->foreignId('id_incidencia')->nullable()->constrained('incidencias', 'id_incidencia')->restrictOnDelete();
            });
            DB::transaction(function (): void {
                foreach (DB::table('adjuntos_incidencias as a')->join('incidencias as i', 'i.id_incidencia', '=', 'a.id_incidencia')->where('a.clase', 'oficio')->select('a.*', 'i.id_personal')->get() as $file) {
                    $existing = DB::table('archivos_correspondencia')->where('id_adjunto_incidencia', $file->id_adjunto)->first();
                    if ($existing) {
                        DB::table('correspondencia')->where('id_correspondencia', $existing->id_correspondencia)->update(['id_incidencia' => $file->id_incidencia]);

                        continue;
                    }
                    $type = DB::table('tipos_correspondencia')->where('nombre', 'Oficio')->value('id_tipo_correspondencia');
                    $type ??= DB::table('tipos_correspondencia')->insertGetId(['nombre' => 'Oficio', 'created_at' => now(), 'updated_at' => now()]);
                    $date = $file->fecha_oficio ?? substr($file->created_at ?? now()->toDateTimeString(), 0, 10);
                    $id = DB::table('correspondencia')->insertGetId([
                        'id_incidencia' => $file->id_incidencia, 'id_tipo_correspondencia' => $type, 'direccion' => 'Emitida',
                        'numero_oficio' => $file->numero_oficio, 'asunto' => $file->asunto, 'remitente' => 'Área de Enseñanza',
                        'fecha_documento' => $date, 'fecha_movimiento' => $date, 'requiere_respuesta' => false,
                        'responsable_id' => $file->user_id, 'creado_por' => $file->user_id, 'estado' => 'En seguimiento',
                        'publicado_at' => $file->created_at ?? now(), 'created_at' => $file->created_at ?? now(), 'updated_at' => now(),
                    ]);
                    DB::table('archivos_correspondencia')->insert(['id_correspondencia' => $id, 'id_adjunto_incidencia' => $file->id_adjunto,
                        'clase' => 'Principal', 'nombre_archivo' => $file->nombre_archivo, 'created_at' => now(), 'updated_at' => now()]);
                    DB::table('destinatarios_correspondencia')->insert(['id_correspondencia' => $id, 'id_personal' => $file->id_personal, 'created_at' => now(), 'updated_at' => now()]);
                    DB::table('historial_correspondencia')->insert(['id_correspondencia' => $id, 'user_id' => $file->user_id,
                        'evento' => 'Oficio trasladado desde Incidencias', 'nota' => 'Se conserva el archivo original y su vínculo con la incidencia. El seguimiento anterior permanece en el historial de la incidencia.', 'created_at' => now(), 'updated_at' => now()]);
                }
            });
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('incidents', function (Blueprint $table) {
            Schema::table('correspondencia', function (Blueprint $table): void {
                $table->dropConstrainedForeignId('id_incidencia');
            });
        });
    }
};
