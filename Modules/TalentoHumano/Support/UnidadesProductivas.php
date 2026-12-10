<?php

namespace Modules\TalentoHumano\Support;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\TalentoHumano\Entities\Area;

/**
 * Consultas de unidades productivas según su estado en Talento Humano (HU-060).
 */
class UnidadesProductivas
{
    /**
     * Áreas que se muestran para los sectores: [sector_id => ['nombre' => …, 'activa' => …]]. Cada sector se enlaza por
     * nombre con su área funcional; el que no tiene área (Servicios Tecnológicos) conserva su nombre y siempre se ofrece.
     */
    public static function areas(): Collection
    {
        $clave = fn (string $nombre) => preg_replace('/^agroindustrial$/', 'agroindustria', Str::lower(Str::ascii($nombre)));
        $areas = Area::all()->keyBy(fn ($a) => $clave($a->nombre));

        return DB::table('sectors')->whereNull('deleted_at')->get(['id', 'name'])
            ->mapWithKeys(function ($s) use ($areas, $clave) {
                $area = $areas->get($clave($s->name));

                return [$s->id => ['nombre' => $area->nombre ?? $s->name, 'activa' => (bool) ($area->activa ?? true)]];
            })
            ->sortBy('nombre');
    }

    /** Áreas que se pueden elegir al crear una unidad: [sector_id => nombre]. Sin las desactivadas en «Niveles y áreas». */
    public static function areasDisponibles(): Collection
    {
        return self::areas()->filter(fn ($a) => $a['activa'])->map(fn ($a) => $a['nombre']);
    }

    /** Ids de las unidades desactivadas. */
    public static function inactivas(): array
    {
        return DB::table('th_unidades_inactivas')->pluck('productive_unit_id')->map(fn ($id) => (int) $id)->all();
    }

    /** Unidades que se pueden ofrecer en registros nuevos. */
    public static function activas(): Builder
    {
        return DB::table('productive_units')->whereNull('deleted_at')->whereNotIn('id', self::inactivas());
    }
}
