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

    /** Primer código de los programas agregados desde Talento Humano: lejos de los códigos reales de SOFIA Plus. */
    public const CODIGO_INTERNO_DESDE = 900000001;

    /**
     * Código para un programa agregado desde el apartado (HU-059A solo pide el nombre). La tabla programs de SICA exige
     * un código SOFIA único, así que se toma el siguiente libre del rango interno, contando también los programas borrados.
     */
    public static function codigoInterno(): int
    {
        $ultimo = DB::table('programs')->where('sofia_code', '>=', self::CODIGO_INTERNO_DESDE)->max('sofia_code');

        return $ultimo ? (int) $ultimo + 1 : self::CODIGO_INTERNO_DESDE;
    }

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
