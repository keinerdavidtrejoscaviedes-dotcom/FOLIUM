<?php

namespace Modules\TalentoHumano\Support;

use Illuminate\Support\Facades\DB;

/**
 * Programas de formación según su estado en Talento Humano (HU-059). La lista del apartado son los tecnólogos,
 * que son los programas que pueden ocupar los cargos de SENA Empresa.
 */
class ProgramasFormacion
{
    public const TIPO = 'Tecnólogo';

    /** Ids de los programas desactivados. */
    public static function inactivos(): array
    {
        return DB::table('th_programas_inactivos')->pluck('program_id')->map(fn ($id) => (int) $id)->all();
    }

    public static function estaInactivo(int $programId): bool
    {
        return DB::table('th_programas_inactivos')->where('program_id', $programId)->exists();
    }
}
