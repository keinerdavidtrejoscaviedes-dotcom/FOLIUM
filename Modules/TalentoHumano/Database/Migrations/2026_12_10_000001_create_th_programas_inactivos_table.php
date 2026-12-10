<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Programas de formación desactivados en Talento Humano (HU-059). La tabla programs es de SICA y no se altera:
 * un programa está inactivo si tiene fila aquí. Lo que ya lo usa (cargos, fichas, convocatorias) lo conserva.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('th_programas_inactivos')) {
            Schema::create('th_programas_inactivos', function (Blueprint $table) {
                $table->id();
                $table->foreignId('program_id')->unique()->constrained('programs')->cascadeOnDelete();
                $table->unsignedBigInteger('inactivado_por')->nullable();
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('th_programas_inactivos');
    }
};
