<?php

namespace Modules\TalentoHumano\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;
use Modules\TalentoHumano\Entities\Area;
use Modules\TalentoHumano\Entities\Cargo;
use Modules\TalentoHumano\Entities\NivelCargo;
use Modules\TalentoHumano\Support\Auditoria;

/**
 * Niveles jerárquicos y áreas funcionales del catálogo de cargos: se consultan, se activan y se desactivan.
 * Un nivel o un área desactivado no se ofrece al crear cargos nuevos y sus cargos activos pasan a inactivos.
 * Al reactivarlo se reactivan sus cargos inactivos (salvo los que dependan de otro nivel o área aún desactivado).
 */
class ParametrosCatalogoController extends Controller
{
    public function index(Request $request)
    {
        $vista = $request->query('vista') === 'areas' ? 'areas' : 'niveles';
        $activos = Cargo::where('estado', 'activo')->selectRaw('nivel, count(*) as total')->groupBy('nivel')->pluck('total', 'nivel');
        $total = Cargo::selectRaw('nivel, count(*) as total')->groupBy('nivel')->pluck('total', 'nivel');
        $estados = NivelCargo::pluck('activo', 'clave');

        $niveles = collect(Cargo::NIVELES)->map(fn ($nombre, $clave) => (object) [
            'clave' => $clave, 'nombre' => $nombre, 'activo' => (bool) ($estados[$clave] ?? true),
            'cargos_activos' => (int) ($activos[$clave] ?? 0), 'cargos' => (int) ($total[$clave] ?? 0),
        ])->values();

        $areas = Area::orderBy('nombre')->get();
        $cargosActivos = Cargo::where('estado', 'activo')->selectRaw('area_id, count(*) as total')->groupBy('area_id')->pluck('total', 'area_id');
        $cargosTotal = Cargo::selectRaw('area_id, count(*) as total')->groupBy('area_id')->pluck('total', 'area_id');
        $plantillas = DB::table('th_plantillas_acta')->whereNull('deleted_at')->where('estado', 'vigente')->selectRaw('area_id, count(*) as total')->groupBy('area_id')->pluck('total', 'area_id');

        return view('talentohumano::lider.parametros.index', [
            'vista' => $vista,
            'niveles' => $niveles,
            'areas' => $areas->map(fn ($a) => (object) [
                'id' => $a->id, 'nombre' => $a->nombre, 'descripcion' => $a->descripcion, 'activa' => $a->activa,
                'cargos_activos' => (int) ($cargosActivos[$a->id] ?? 0), 'cargos' => (int) ($cargosTotal[$a->id] ?? 0),
                'plantillas' => (int) ($plantillas[$a->id] ?? 0),
            ]),
        ]);
    }

    public function nivel(Request $request, string $clave)
    {
        abort_unless(isset(Cargo::NIVELES[$clave]), 404);
        $datos = $request->validate(['activo' => ['required', 'boolean']]);
        $activo = (bool) $datos['activo'];
        $nivel = NivelCargo::firstOrCreate(['clave' => $clave], ['activo' => true]);

        if ($nivel->activo === $activo) {
            return back()->with('success', 'El nivel ya estaba ' . ($activo ? 'activo' : 'desactivado'));
        }
        if (!$activo && NivelCargo::where('activo', true)->where('id', '!=', $nivel->id)->doesntExist()) {
            return back()->with('error', 'Debe quedar al menos un nivel activo para poder crear cargos');
        }

        $inactivados = DB::transaction(function () use ($nivel, $activo, $clave) {
            $nivel->update(['activo' => $activo]);
            $areasInactivas = Area::where('activa', false)->pluck('id');
            $n = $activo
                ? $this->cambiarCargos(Cargo::where('nivel', $clave)->whereNotIn('area_id', $areasInactivas), 'inactivo', 'activo')
                : $this->cambiarCargos(Cargo::where('nivel', $clave), 'activo', 'inactivo');
            Auditoria::registrar($activo ? 'nivel_activado' : 'nivel_desactivado', $nivel, ['activo' => !$activo], ['activo' => $activo, 'nombre' => $nivel->nombre(), 'cargos_cambiados' => $n]);

            return $n;
        });

        return back()->with('success', $activo
            ? "Nivel «{$nivel->nombre()}» activado: ya se ofrece al crear cargos y se reactivaron {$inactivados} cargos de este nivel"
            : "Nivel «{$nivel->nombre()}» desactivado: no se ofrecerá en cargos nuevos y se inactivaron {$inactivados} cargos de este nivel");
    }

    public function area(Request $request, Area $area)
    {
        $datos = $request->validate(['activa' => ['required', 'boolean']]);
        $activa = (bool) $datos['activa'];

        if ($area->activa === $activa) {
            return back()->with('success', 'El área ya estaba ' . ($activa ? 'activa' : 'desactivada'));
        }
        if (!$activa && Area::where('activa', true)->where('id', '!=', $area->id)->doesntExist()) {
            return back()->with('error', 'Debe quedar al menos un área activa para poder crear cargos');
        }

        $inactivados = DB::transaction(function () use ($area, $activa) {
            $area->update(['activa' => $activa]);
            $nivelesInactivos = NivelCargo::where('activo', false)->pluck('clave');
            $n = $activa
                ? $this->cambiarCargos(Cargo::where('area_id', $area->id)->whereNotIn('nivel', $nivelesInactivos), 'inactivo', 'activo')
                : $this->cambiarCargos(Cargo::where('area_id', $area->id), 'activo', 'inactivo');
            Auditoria::registrar($activa ? 'area_funcional_activada' : 'area_funcional_desactivada', $area, ['activa' => !$activa], ['activa' => $activa, 'nombre' => $area->nombre, 'cargos_cambiados' => $n]);

            return $n;
        });

        return back()->with('success', $activa
            ? "Área «{$area->nombre}» activada: ya se ofrece al crear cargos y plantillas y se reactivaron {$inactivados} cargos de esta área"
            : "Área «{$area->nombre}» desactivada: no se ofrecerá en cargos ni plantillas nuevos y se inactivaron {$inactivados} cargos de esta área");
    }

    /** Pasa los cargos de la consulta de un estado a otro, uno a uno para dejar auditoría de cada cargo. */
    private function cambiarCargos($consulta, string $desde, string $hacia): int
    {
        $cargos = $consulta->where('estado', $desde)->get();
        foreach ($cargos as $cargo) {
            $cargo->update(['estado' => $hacia]);
            Auditoria::registrar($hacia === 'activo' ? 'reactivado' : 'inactivado', $cargo, ['estado' => $desde], ['estado' => $hacia]);
        }

        return $cargos->count();
    }
}
