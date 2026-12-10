<?php

namespace Modules\TalentoHumano\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Modules\SICA\Entities\ProductiveUnit;
use Modules\TalentoHumano\Support\Auditoria;
use Modules\TalentoHumano\Support\UnidadesProductivas;

/**
 * Unidades productivas: consultar, agregar, desactivar y activar (HU-060A a HU-060D). Solo el Administrador.
 * El «Área» se guarda como el sector de SICA; un área desactivada en «Niveles y áreas» no se ofrece.
 */
class UnidadesProductivasController extends Controller
{
    public function index(Request $request)
    {
        $inactivas = UnidadesProductivas::inactivas();
        $estado = in_array($request->query('estado'), ['activas', 'inactivas']) ? $request->query('estado') : 'todas';
        $texto = trim((string) $request->query('q'));

        return view('talentohumano::lider.unidades.index', [
            'unidades' => DB::table('productive_units as u')
                ->leftJoin('people as p', 'p.id', '=', 'u.person_id')
                ->whereNull('u.deleted_at')
                ->when($texto !== '', fn ($q) => $q->where('u.name', 'like', '%' . addcslashes($texto, '%_\\') . '%'))
                ->when($estado === 'activas', fn ($q) => $q->whereNotIn('u.id', $inactivas))
                ->when($estado === 'inactivas', fn ($q) => $q->whereIn('u.id', $inactivas))
                ->orderBy('u.name')
                ->select('u.id', 'u.name', 'u.description', 'u.sector_id')
                ->selectRaw("CONCAT_WS(' ', p.first_name, p.first_last_name, p.second_last_name) as responsable")
                ->paginate(10)
                ->withQueryString(),
            'inactivas' => $inactivas,
            'estado' => $estado,
            'texto' => $texto,
            'areas' => UnidadesProductivas::areasDisponibles(),
            'nombresArea' => UnidadesProductivas::areas()->map(fn ($a) => $a['nombre']),
            'responsables' => $this->responsables(),
            'finca' => $this->finca(),
        ]);
    }

    public function store(Request $request)
    {
        $request->merge(['name' => trim(preg_replace('/\s+/', ' ', (string) $request->input('name')))]);
        $datos = $request->validateWithBag('unidad', [
            'name' => ['required', 'string', 'max:255'],
            'sector_id' => ['required', Rule::in(UnidadesProductivas::areasDisponibles()->keys())],
            'description' => ['required', 'string', 'max:2000'],
            'person_id' => ['required', Rule::in($this->responsables()->keys())],
        ], [
            'required' => 'Este campo es obligatorio',
            'max' => 'No puede superar :max caracteres',
            'sector_id.in' => 'El área seleccionada no está disponible',
            'person_id.in' => 'Seleccione una persona de la lista',
        ]);

        // HU-060A, esc. 3 y 4: no se repite el nombre; si la que existe está inactiva se ofrece activarla
        $existente = DB::table('productive_units')->where('name', $datos['name'])->first(['id', 'deleted_at']);
        if ($existente) {
            $inactiva = !$existente->deleted_at && in_array((int) $existente->id, UnidadesProductivas::inactivas(), true);

            return back()->withInput()->withErrors(['name' => $inactiva
                ? 'Ya existe una unidad productiva con ese nombre, pero está inactiva'
                : 'Ya existe una unidad productiva con ese nombre'], 'unidad')
                ->with('ofrecer_activar', $inactiva ? ['id' => $existente->id, 'nombre' => $datos['name']] : null);
        }

        $finca = $this->finca();
        if (!$finca) {
            return back()->withInput()->with('error', 'No hay una finca registrada en el sistema.');
        }

        $unidad = ProductiveUnit::create($datos + ['farm_id' => $finca->id]);
        Auditoria::registrar('unidad_productiva_creada', $unidad, [], ['nombre' => $unidad->name]);

        return redirect()->route('talentohumano.lider.unidades.index')->with('success', "Unidad productiva «{$unidad->name}» guardada correctamente");
    }

    public function estado(Request $request, int $unidad)
    {
        $activa = (bool) $request->validate(['activa' => ['required', 'boolean']])['activa'];
        $modelo = ProductiveUnit::findOrFail($unidad);
        $estabaActiva = !in_array($modelo->id, UnidadesProductivas::inactivas(), true);

        if ($activa === $estabaActiva) {
            return back()->with('info', 'La unidad productiva ya estaba ' . ($activa ? 'activa' : 'inactiva'));
        }

        // Solo cambia lo que se ofrece en registros nuevos: las asignaciones y actas que ya la usan la conservan (HU-060B, esc. 4)
        if ($activa) {
            DB::table('th_unidades_inactivas')->where('productive_unit_id', $modelo->id)->delete();
        } else {
            DB::table('th_unidades_inactivas')->insert([
                'productive_unit_id' => $modelo->id, 'inactivada_por' => $request->user()->person_id, 'created_at' => now(), 'updated_at' => now(),
            ]);
        }
        Auditoria::registrar($activa ? 'unidad_productiva_activada' : 'unidad_productiva_desactivada', $modelo,
            ['activa' => !$activa], ['activa' => $activa, 'nombre' => $modelo->name]);

        return back()->with('success', "Unidad productiva «{$modelo->name}» " . ($activa ? 'activada' : 'desactivada') . ' correctamente');
    }

    /** Finca del centro de formación (la primera registrada en SICA): a ella quedan las unidades nuevas. */
    private function finca(): ?object
    {
        return DB::table('farms')->whereNull('deleted_at')->orderBy('id')->first(['id', 'name', 'description']);
    }

    /** Funcionarios y contratistas activos que pueden quedar como responsables: [person_id => nombre]. */
    private function responsables()
    {
        $personas = DB::table('employees')->whereNull('deleted_at')->where('state', 'Activo')->select('person_id')
            ->union(DB::table('contractors')->whereNull('deleted_at')->where('state', 'Activo')->select('person_id'));

        return DB::table('people')->whereIn('id', $personas)->orderBy('first_name')
            ->selectRaw("id, CONCAT_WS(' ', first_name, first_last_name, second_last_name) as nombre")
            ->pluck('nombre', 'id');
    }
}
