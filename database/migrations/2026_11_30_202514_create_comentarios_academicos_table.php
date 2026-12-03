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
        Schema::create('comentarios_academicos', function (Blueprint $table) {
            $table->id('id_comentario');
            $table->foreignId('id_documento')->constrained('documentos_investigacion', 'id_documento')->restrictOnDelete();
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->unsignedSmallInteger('pagina')->nullable();
            $table->string('apartado', 150);
            $table->string('valoracion', 30);
            $table->text('fragmento')->nullable();
            $table->text('comentario');
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('comentarios_academicos');
    }
};
