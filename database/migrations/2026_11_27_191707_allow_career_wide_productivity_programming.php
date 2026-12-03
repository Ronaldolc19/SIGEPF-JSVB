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
        Schema::table('programacion_productividad', function (Blueprint $table): void {
            $table->unsignedBigInteger('id_unidad')->nullable()->change();
            $table->unsignedBigInteger('id_unidad_medida')->nullable()->change();
            $table->string('unidad_medida', 150)->nullable()->change();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (DB::table('programacion_productividad')->whereNull('id_unidad')->orWhereNull('id_unidad_medida')->exists()) {
            throw new RuntimeException('Existen actividades por carrera sin unidad o medida. No se pueden volver obligatorios estos campos.');
        }
        Schema::table('programacion_productividad', function (Blueprint $table): void {
            $table->unsignedBigInteger('id_unidad')->nullable(false)->change();
            $table->unsignedBigInteger('id_unidad_medida')->nullable(false)->change();
            $table->string('unidad_medida', 150)->nullable(false)->change();
        });
    }
};
