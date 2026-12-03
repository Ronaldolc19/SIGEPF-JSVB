<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('prealtas_personal', function (Blueprint $table) {
            $table->id('id_prealta');
            $table->foreignId('user_id')->unique()->constrained('users')->restrictOnDelete();
            $table->string('nombre');
            $table->string('ap');
            $table->string('am')->nullable();
            $table->string('correo')->unique();
            $table->string('curp', 18)->unique();
            $table->foreignId('id_carrera')->constrained('carreras', 'id_carrera')->restrictOnDelete();
            $table->foreignId('id_promocion')->constrained('promociones', 'id_promocion')->restrictOnDelete();
            $table->foreignId('id_personal')->nullable()->constrained('personal_formacion', 'id_personal')->restrictOnDelete();
            $table->foreignId('creado_por')->constrained('users')->restrictOnDelete();
            $table->timestamp('completado_at')->nullable();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('prealtas_personal');
    }
};
