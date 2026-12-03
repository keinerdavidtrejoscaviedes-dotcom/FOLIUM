<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Cargos activados de la fase que acompaña cada instructor técnico. Como los cargos activos cambian en cada fase,
 * el vínculo es con el cargo activado (fase + cargo), no con el cargo del catálogo. Un cargo puede tener uno o varios
 * instructores técnicos y un instructor puede acompañar varios cargos.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('th_designacion_cargos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('designacion_id')->constrained('th_designaciones')->cascadeOnDelete();
            $table->foreignId('cargo_activado_id')->constrained('th_cargos_activados')->cascadeOnDelete();
            $table->unique(['designacion_id', 'cargo_activado_id'], 'th_desig_cargo_unique');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('th_designacion_cargos');
    }
};
