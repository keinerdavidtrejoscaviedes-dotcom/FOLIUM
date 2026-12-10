<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Unidades productivas desactivadas en Talento Humano (HU-060). La tabla productive_units es de SICA y no se altera:
 * una unidad está inactiva si tiene fila aquí.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('th_unidades_inactivas')) {
            Schema::create('th_unidades_inactivas', function (Blueprint $table) {
                $table->id();
                $table->foreignId('productive_unit_id')->unique()->constrained('productive_units')->cascadeOnDelete();
                $table->unsignedBigInteger('inactivada_por')->nullable();
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('th_unidades_inactivas');
    }
};
