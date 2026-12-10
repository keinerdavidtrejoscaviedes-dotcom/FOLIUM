<?php

namespace Modules\TalentoHumano\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Modules\SICA\Entities\Program;
use Modules\TalentoHumano\Support\Auditoria;
use Modules\TalentoHumano\Support\ProgramasFormacion;

/**
 * Programas de formación: consultar, agregar, desactivar y activar (HU-059A a HU-059D). Solo el Administrador.
 * Desactivar solo cambia lo que se ofrece en registros nuevos: cargos, fichas y convocatorias que ya lo tienen lo conservan.
 */
class ProgramasFormacionController extends Controller
{
    public function index(Request $request)
    {
        $inactivos = ProgramasFormacion::inactivos();
        $estado = in_array($request->query('estado'), ['activos', 'inactivos']) ? $request->query('estado') : 'todos';
        $texto = trim((string) $request->query('q'));

        return view('talentohumano::lider.programas.index', [
            'programas' => DB::table('programs as p')
                ->leftJoin('knowledge_networks as kn', 'kn.id', '=', 'p.knowledge_network_id')
                ->whereNull('p.deleted_at')->where('p.program_type', ProgramasFormacion::TIPO)
                ->when($texto !== '', fn ($q) => $q->where(fn ($q2) => $q2->where('p.name', 'like', '%' . addcslashes($texto, '%_\\') . '%')
                    ->orWhere('p.sofia_code', 'like', addcslashes($texto, '%_\\') . '%')))
                ->when($estado === 'activos', fn ($q) => $q->whereNotIn('p.id', $inactivos))
                ->when($estado === 'inactivos', fn ($q) => $q->whereIn('p.id', $inactivos))
                ->orderBy('p.name')->orderBy('p.sofia_code')
                ->select('p.id', 'p.name', 'p.sofia_code', 'p.modality', 'kn.name as red')
                ->paginate(10)
                ->withQueryString(),
            'inactivos' => $inactivos,
            'estado' => $estado,
            'texto' => $texto,
        ]);
    }

    public function store(Request $request)
    {
        $request->merge([
            'name' => trim(preg_replace('/\s+/u', ' ', (string) $request->input('name'))),
            'sofia_code' => trim((string) $request->input('sofia_code')),
        ]);
        $datos = $request->validateWithBag('programa', [
            'name' => ['required', 'string', 'max:255'],
            'sofia_code' => ['required', 'integer', 'min:1', 'max:4294967295'],
        ], [
            'required' => 'Este campo es obligatorio',
            'max' => 'No puede superar :max caracteres',
            'sofia_code.integer' => 'Escriba solo números',
            'sofia_code.min' => 'Escriba un código mayor que cero',
            'sofia_code.max' => 'El código es demasiado largo',
        ]);

        // HU-059A, esc. 3 y 4: no se repite el nombre (sin importar mayúsculas); si el que existe está inactivo se ofrece activarlo
        $existente = DB::table('programs')->whereNull('deleted_at')->where('program_type', ProgramasFormacion::TIPO)
            ->whereRaw('LOWER(name) = ?', [mb_strtolower($datos['name'])])->first(['id', 'name']);
        if ($existente) {
            $inactivo = ProgramasFormacion::estaInactivo($existente->id);

            return back()->withInput()->withErrors(['name' => $inactivo
                ? 'Ya existe un programa de formación con ese nombre, pero está inactivo'
                : 'Ya existe un programa de formación con ese nombre'], 'programa')
                ->with('ofrecer_activar', $inactivo ? ['id' => $existente->id, 'nombre' => $existente->name] : null);
        }
        if (DB::table('programs')->where('sofia_code', $datos['sofia_code'])->exists()) {
            return back()->withInput()->withErrors(['sofia_code' => 'Ya existe un programa con ese código SOFIA'], 'programa');
        }

        $programa = Program::create([
            'name' => $datos['name'],
            'sofia_code' => (int) $datos['sofia_code'],
            'version' => 1,
            'training_type' => 'Titulada',
            'knowledge_network_id' => DB::table('knowledge_networks')->where('id', 1)->value('id') ?? DB::table('knowledge_networks')->min('id'),
            'program_type' => ProgramasFormacion::TIPO,
            'maximum_duration' => 0,
            'modality' => 'Presencial',
        ]);
        Auditoria::registrar('programa_formacion_creado', $programa, [], ['nombre' => $programa->name, 'codigo_sofia' => $programa->sofia_code]);

        return redirect()->route('talentohumano.lider.programas.index')->with('success', "Programa de formación «{$programa->name}» guardado correctamente");
    }

    public function estado(Request $request, int $programa)
    {
        $activo = (bool) $request->validate(['activo' => ['required', 'boolean']])['activo'];
        $modelo = Program::where('program_type', ProgramasFormacion::TIPO)->findOrFail($programa);
        $estabaActivo = !ProgramasFormacion::estaInactivo($modelo->id);

        if ($activo === $estabaActivo) {
            return back()->with('info', 'El programa de formación ya estaba ' . ($activo ? 'activo' : 'inactivo'));
        }

        // HU-059B, esc. 3: solo cambia lo que se ofrece en registros nuevos; cargos, fichas y postulaciones lo conservan
        if ($activo) {
            DB::table('th_programas_inactivos')->where('program_id', $modelo->id)->delete();
        } else {
            DB::table('th_programas_inactivos')->insert([
                'program_id' => $modelo->id, 'inactivado_por' => $request->user()->person_id, 'created_at' => now(), 'updated_at' => now(),
            ]);
        }
        Auditoria::registrar($activo ? 'programa_formacion_activado' : 'programa_formacion_desactivado', $modelo,
            ['activo' => !$activo], ['activo' => $activo, 'nombre' => $modelo->name]);

        return back()->with('success', "Programa de formación «{$modelo->name}» " . ($activo ? 'activado' : 'desactivado') . ' correctamente');
    }
}
