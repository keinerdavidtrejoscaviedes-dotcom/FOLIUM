<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Niveles jerárquicos y áreas funcionales que se pueden activar o desactivar desde el sistema.
 * Los niveles siguen definidos en Cargo::NIVELES (llevan reglas propias); th_niveles solo guarda si cada uno está activo.
 * Un nivel o un área desactivado no se ofrece al crear cargos, pero los cargos que ya lo tienen lo conservan.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasColumn('th_areas', 'activa')) {
            Schema::table('th_areas', function (Blueprint $table) {
                $table->boolean('activa')->default(true)->after('descripcion');
            });
        }

        if (!Schema::hasTable('th_niveles')) {
            Schema::create('th_niveles', function (Blueprint $table) {
                $table->id();
                $table->string('clave', 20)->unique();
                $table->boolean('activo')->default(true);
                $table->timestamps();
            });
        }

        foreach (['Gerente', 'Gestor', 'Lider', 'Equipo'] as $clave) {
            DB::table('th_niveles')->updateOrInsert(['clave' => $clave], ['created_at' => now(), 'updated_at' => now()]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('th_niveles');
        if (Schema::hasColumn('th_areas', 'activa')) {
            Schema::table('th_areas', fn (Blueprint $table) => $table->dropColumn('activa'));
        }
    }
};
