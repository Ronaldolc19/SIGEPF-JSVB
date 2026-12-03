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
        Schema::table('categorias_productividad', function (Blueprint $table): void {
            $table->foreignId('id_carrera')->nullable()->constrained('carreras', 'id_carrera')->restrictOnDelete();
            $table->dropUnique(['nombre']);
            $table->unique(['id_carrera', 'nombre'], 'categoria_carrera_nombre_unique');
        });
        foreach (DB::table('programacion_productividad')->select('id_categoria_productividad', 'id_carrera')->distinct()->get() as $pair) {
            $category = DB::table('categorias_productividad')->where('id_categoria_productividad', $pair->id_categoria_productividad)->first();
            if (! $category) {
                continue;
            }
            $id = DB::table('categorias_productividad')->where('nombre', $category->nombre)->where('id_carrera', $pair->id_carrera)->value('id_categoria_productividad');
            $id ??= DB::table('categorias_productividad')->insertGetId(['nombre' => $category->nombre, 'id_carrera' => $pair->id_carrera, 'created_at' => now(), 'updated_at' => now(), 'deleted_at' => $category->deleted_at]);
            DB::table('programacion_productividad')->where('id_categoria_productividad', $pair->id_categoria_productividad)->where('id_carrera', $pair->id_carrera)->update(['id_categoria_productividad' => $id]);
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (DB::table('categorias_productividad')->select('nombre')->groupBy('nombre')->havingRaw('COUNT(*) > 1')->exists()) {
            throw new RuntimeException('Consolida las categorías repetidas antes de revertir la relación con carreras.');
        }
        Schema::table('categorias_productividad', function (Blueprint $table): void {
            $table->dropUnique('categoria_carrera_nombre_unique');
            $table->dropConstrainedForeignId('id_carrera');
            $table->unique('nombre');
        });
    }
};
