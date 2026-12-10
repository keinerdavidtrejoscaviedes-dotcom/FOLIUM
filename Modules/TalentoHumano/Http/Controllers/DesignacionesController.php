<?php

namespace Modules\TalentoHumano\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Modules\SICA\Entities\Program;
use Modules\TalentoHumano\Entities\CargoActivado;
use Modules\TalentoHumano\Entities\Designacion;
use Modules\TalentoHumano\Entities\Fase;
use Modules\TalentoHumano\Support\Auditoria;
use Modules\TalentoHumano\Support\ProgramasFormacion;
use Modules\TalentoHumano\Support\Instructores;

/**
 * Designaciones de instructores (RF-016; HU-009 y HU-010).
 */
class DesignacionesController extends Controller
{
    public function index(Request $request)
    {
        $vista = in_array($request->query('vista'), ['vigentes', 'historial', 'psicologos']) ? $request->query('vista') : 'vigentes';
        $relaciones = ['persona', 'programa', 'fase', 'asignadaPor', 'retiradaPor', 'cargosActivados.cargo'];
        $vigentes = Designacion::vigentes()->with($relaciones)->orderByRaw("FIELD(tipo, 'lider_estrategia', 'instructor_th', 'instructor_tecnico')")->latest('id')->get();
        $instructores = Instructores::designables();

        return view('talentohumano::lider.designaciones.index', [
            'vista' => $vista,
            'vigentes' => $vigentes,
            'historial' => Designacion::retiradas()->with($relaciones)->latest('fecha_retiro')->latest('id')->get(),
            'psicologos' => Instructores::psicologos(),
            'instructores' => $instructores,
            'correos' => $instructores->pluck('correo', 'id'),
            'programas' => $this->programas($vigentes->pluck('program_id')->filter()->all()),
            'fase' => Fase::actual(),
            'cargosFase' => $this->cargosFase(),
            'conteo' => $vigentes->countBy('tipo'),
        ]);
    }

    /**
     * Nueva designación (HU-009). Se pueden marcar una o varias a la vez (HU-007A, esc. 3).
     */
    public function store(Request $request)
    {
        $datos = $this->validar($request);
        $fase = $request->input('vigencia') === 'fase' ? Fase::actual() : null;
        $tipos = array_values(array_unique($datos['tipos']));

        // Solo un Líder de la estrategia vigente (HU-009, esc. 7)
        if (in_array('lider_estrategia', $tipos, true) && Designacion::vigentes()->where('tipo', 'lider_estrategia')->exists()) {
            throw ValidationException::withMessages(['tipo' => 'Solo puede haber un Líder de la estrategia por fase. Retire primero la designación actual'])->errorBag('designar');
        }
        $repetidas = collect($tipos)->filter(fn ($tipo) => Designacion::vigentes()->where('person_id', $datos['person_id'])->where('tipo', $tipo)
            ->where('program_id', $tipo === 'instructor_tecnico' ? $datos['program_id'] : null)->exists());
        if ($repetidas->isNotEmpty()) {
            // HU-007A, esc. 5: una sola repetida usa el texto de la historia; con varias se nombran cuáles
            $mensaje = $repetidas->count() === 1
                ? 'El instructor ya tiene esta designación vigente'
                : 'El instructor ya tiene vigentes estas designaciones: ' . $repetidas->map(fn ($tipo) => Designacion::TIPOS[$tipo])->implode(', ');
            throw ValidationException::withMessages(['person_id' => $mensaje])->errorBag('designar');
        }

        DB::transaction(function () use ($tipos, $datos, $fase) {
            foreach ($tipos as $tipo) {
                $designacion = Designacion::create([
                    'person_id' => $datos['person_id'],
                    'tipo' => $tipo,
                    'program_id' => $tipo === 'instructor_tecnico' ? $datos['program_id'] : null,
                    'fase_id' => $fase?->id,
                    'asignada_por' => auth()->user()->person_id,
                ]);
                if ($tipo === 'instructor_tecnico') {
                    $designacion->cargosActivados()->sync($datos['cargos'] ?? []);
                }
                Auditoria::registrar('designacion_asignada', $designacion, [], $this->instantanea($designacion));
            }
        });

        $mensaje = count($tipos) > 1 ? count($tipos) . ' designaciones asignadas.' : 'Designación asignada.';

        return redirect()->route('talentohumano.lider.designaciones.index')->with('success', $mensaje . ' El instructor ya ve sus funciones en FOLIUM.');
    }

    /**
     * La función pasa a otro instructor y/o cambia de designación; la anterior queda en el historial (HU-010, esc. 2).
     */
    public function reasignar(Request $request, Designacion $designacion)
    {
        abort_if($designacion->fecha_retiro, 404);
        $datos = $request->validateWithBag('reasignar', [
            'person_id' => ['nullable', 'integer', function ($campo, $valor, $falla) {
                if (!Instructores::esDesignable((int) $valor)) {
                    $falla('Seleccione un instructor de la lista');
                }
            }],
            'tipo' => ['required', Rule::in(array_keys(Designacion::TIPOS))],
            'program_id' => ['required_if:tipo,instructor_tecnico', 'nullable', Rule::in($this->programas()->pluck('id'))],
            'motivo' => ['required', 'string', 'max:200'],
        ], [
            'required' => 'Este campo es obligatorio',
            'tipo.in' => 'Seleccione una designación de la lista',
            'program_id.required_if' => 'Indique el programa de formación del instructor técnico',
            'program_id.in' => 'Seleccione un programa de formación de la lista',
        ]);
        $persona = (int) ($datos['person_id'] ?? $designacion->person_id);
        $programa = $datos['tipo'] === 'instructor_tecnico' ? (int) $datos['program_id'] : null;

        if ($persona === (int) $designacion->person_id && $datos['tipo'] === $designacion->tipo && $programa === ($designacion->program_id ? (int) $designacion->program_id : null)) {
            throw ValidationException::withMessages(['person_id' => 'No hay cambios: elija otro instructor u otra designación'])->errorBag('reasignar');
        }
        // Solo un Líder de la estrategia vigente (HU-009, esc. 7)
        if ($datos['tipo'] === 'lider_estrategia' && $designacion->tipo !== 'lider_estrategia'
            && Designacion::vigentes()->where('tipo', 'lider_estrategia')->exists()) {
            throw ValidationException::withMessages(['tipo' => 'Solo puede haber un Líder de la estrategia por fase. Retire primero la designación actual'])->errorBag('reasignar');
        }
        $repetida = Designacion::vigentes()->whereKeyNot($designacion->id)->where('person_id', $persona)
            ->where('tipo', $datos['tipo'])->where('program_id', $programa)->exists();
        if ($repetida) {
            throw ValidationException::withMessages(['person_id' => 'El instructor ya tiene esta designación vigente'])->errorBag('reasignar');
        }

        // HU-007D esc. 2: con pendientes en un proceso en curso no se reasigna, igual que al retirar (HU-007C esc. 2)
        if ($pendientes = $designacion->pendientes()) {
            return back()
                ->with('error', 'No se puede retirar: el instructor tiene pendientes en un proceso en curso')
                ->with('pendientes', ['designacion' => $designacion->id, 'nombre' => $this->nombre($designacion), 'lista' => $pendientes]);
        }

        $nueva = DB::transaction(function () use ($designacion, $datos, $persona, $programa) {
            $nueva = Designacion::create([
                'person_id' => $persona,
                'tipo' => $datos['tipo'],
                'program_id' => $programa,
                'fase_id' => $designacion->fase_id,
                'asignada_por' => auth()->user()->person_id,
            ]);
            // Si sigue siendo instructor técnico, los cargos de la fase pasan a la nueva designación
            if ($datos['tipo'] === 'instructor_tecnico' && $designacion->tipo === 'instructor_tecnico') {
                $nueva->cargosActivados()->sync($designacion->cargosActivados()->pluck('th_cargos_activados.id'));
            }
            $cambio = $persona !== (int) $designacion->person_id ? 'Reasignada a ' . $this->nombre($nueva) : 'Cambiada a ' . $nueva->nombreTipo();
            $this->retirarDesignacion($designacion, $cambio . ': ' . $datos['motivo']);
            Auditoria::registrar('designacion_reasignada', $nueva, $this->instantanea($designacion), $this->instantanea($nueva));

            return $nueva;
        });

        return redirect()->route('talentohumano.lider.designaciones.index')
            ->with('success', 'Designación reasignada: ' . $this->nombre($nueva) . ' · ' . $nueva->nombreTipo() . '.');
    }

    /**
     * Cambia la vigencia o el programa de una designación vigente (HU-007B).
     */
    public function actualizar(Request $request, Designacion $designacion)
    {
        abort_if($designacion->fecha_retiro, 404);
        $tecnico = $designacion->tipo === 'instructor_tecnico';
        $datos = $request->validateWithBag('modificar', [
            'vigencia' => ['required', Rule::in(Fase::actual() ? ['indefinida', 'fase'] : ['indefinida'])],
            'program_id' => [$tecnico ? 'required' : 'nullable', Rule::in($this->programas(array_filter([$designacion->program_id]))->pluck('id'))],
            'cargos' => ['nullable', 'array'],
            'cargos.*' => ['integer', Rule::in($this->cargosFase()->pluck('id'))],
        ], [
            'required' => 'Este campo es obligatorio',
            'program_id.required' => 'Indique el programa de formación del instructor técnico',
            'program_id.in' => 'Seleccione un programa de formación de la lista',
            'vigencia.in' => 'No hay una fase en curso: la vigencia debe ser indefinida',
            'cargos.*.in' => 'Seleccione cargos activados de la fase actual',
        ]);

        $nuevos = [
            'fase_id' => $datos['vigencia'] === 'fase' ? Fase::actual()->id : null,
            'program_id' => $tecnico ? (int) $datos['program_id'] : null,
        ];
        // Solo se cambian los cargos de la fase actual; los vínculos de fases anteriores se conservan como historial
        $idsFase = $this->cargosFase()->pluck('id')->map(fn ($id) => (int) $id);
        $cargosAntes = $designacion->cargosActivados()->pluck('th_cargos_activados.id')->map(fn ($id) => (int) $id);
        $cargosNuevos = $tecnico ? collect($datos['cargos'] ?? [])->map(fn ($id) => (int) $id) : collect();
        $cargosFinales = $cargosAntes->diff($idsFase)->merge($cargosNuevos)->unique()->sort()->values();
        $cambianCargos = $tecnico && $cargosFinales->all() != $cargosAntes->sort()->values()->all();

        if ($nuevos['fase_id'] == $designacion->fase_id && $nuevos['program_id'] == $designacion->program_id && !$cambianCargos) {
            return back()->with('info', 'No se detectaron cambios');
        }

        $antes = $this->instantanea($designacion);
        DB::transaction(function () use ($designacion, $nuevos, $tecnico, $cargosFinales) {
            $designacion->update($nuevos);
            if ($tecnico) {
                $designacion->cargosActivados()->sync($cargosFinales->all());
            }
        });
        Auditoria::registrar('designacion_modificada', $designacion, $antes, $this->instantanea($designacion->fresh()));

        return back()->with('success', 'Designación actualizada correctamente');
    }

    /**
     * Retiro de una designación sin borrarla (HU-010, esc. 1 y 3).
     */
    public function retirar(Request $request, Designacion $designacion)
    {
        abort_if($designacion->fecha_retiro, 404);
        $datos = $request->validateWithBag('retirar', ['motivo' => ['required', 'string', 'max:200']], ['required' => 'Este campo es obligatorio']);

        if ($pendientes = $designacion->pendientes()) {
            return back()
                ->with('error', 'No se puede retirar: el instructor tiene pendientes en un proceso en curso')
                ->with('pendientes', ['designacion' => $designacion->id, 'nombre' => $this->nombre($designacion), 'lista' => $pendientes]);
        }

        $antes = $this->instantanea($designacion);
        $this->retirarDesignacion($designacion, $datos['motivo']);
        Auditoria::registrar('designacion_retirada', $designacion, $antes, $this->instantanea($designacion->fresh()));

        return back()->with('success', 'Designación retirada. Se conserva en el historial.');
    }

    private function retirarDesignacion(Designacion $designacion, string $motivo): void
    {
        $designacion->update([
            'fecha_retiro' => now()->toDateString(),
            'retirada_por' => auth()->user()->person_id,
            'motivo_retiro' => mb_substr($motivo, 0, 255),
        ]);
    }

    private function validar(Request $request): array
    {
        // Compatibilidad: una sola designación enviada como «tipo»
        if (!$request->has('tipos') && $request->filled('tipo')) {
            $request->merge(['tipos' => [$request->input('tipo')]]);
        }

        return $request->validateWithBag('designar', [
            'person_id' => ['required', 'integer', function ($campo, $valor, $falla) {
                if (!Instructores::esDesignable((int) $valor)) {
                    $falla('Seleccione un instructor de la lista: las designaciones son solo para instructores');
                }
            }],
            'tipos' => ['required', 'array', 'min:1'],
            'tipos.*' => [Rule::in(array_keys(Designacion::TIPOS))],
            'program_id' => [Rule::requiredIf(in_array('instructor_tecnico', (array) $request->input('tipos'), true)), 'nullable', Rule::in($this->programas()->pluck('id'))],
            'vigencia' => ['required', Rule::in(Fase::actual() ? ['indefinida', 'fase'] : ['indefinida'])],
            'cargos' => ['nullable', 'array'],
            'cargos.*' => ['integer', Rule::in($this->cargosFase()->pluck('id'))],
        ], [
            'required' => 'Este campo es obligatorio',
            'cargos.*.in' => 'Seleccione cargos activados de la fase actual',
            'tipos.required' => 'Marque al menos una designación',
            'tipos.min' => 'Marque al menos una designación',
            'tipos.*.in' => 'Seleccione una designación de la lista',
            'program_id.required' => 'Indique el programa de formación del instructor técnico',
            'program_id.in' => 'Seleccione un programa de formación de la lista',
            'person_id.integer' => 'Seleccione un instructor de la lista',
            'vigencia.in' => 'No hay una fase en curso: la vigencia debe ser indefinida',
        ]);
    }

    /**
     * Cargos activados en la fase actual: los que se le pueden vincular a un instructor técnico.
     */
    private function cargosFase()
    {
        $fase = Fase::actual();

        return $fase
            ? CargoActivado::with('cargo')->where('fase_id', $fase->id)->get()->sortBy(fn ($c) => $c->cargo?->nombre)->values()
            : collect();
    }

    /**
     * Programas de los instructores técnicos: los tecnólogos compatibles de algún cargo del catálogo. Los inactivos no se
     * ofrecen (HU-059B), salvo los que ya tiene una designación vigente ($conservar).
     */
    private function programas(array $conservar = [])
    {
        return Program::whereIn('id', DB::table('th_cargo_programas')->select('program_id'))
            ->where(fn ($q) => $q->whereNotIn('id', ProgramasFormacion::inactivos())->orWhereIn('id', $conservar))->with('knowledge_network:id,name')->orderBy('name')->orderBy('sofia_code')->get(['id', 'name', 'sofia_code', 'modality', 'knowledge_network_id']);
    }

    private function nombre(Designacion $designacion): string
    {
        $persona = $designacion->persona;

        return trim($persona->first_name . ' ' . $persona->first_last_name . ' ' . $persona->second_last_name);
    }

    private function instantanea(Designacion $designacion): array
    {
        $designacion->load(['persona', 'programa', 'fase', 'cargosActivados.cargo']);

        return [
            'instructor' => $this->nombre($designacion),
            'designacion' => $designacion->nombreTipo(),
            'programa' => $designacion->programa?->name,
            'cargos' => $designacion->cargosDeFase()->map(fn ($c) => $c->cargo?->nombre)->filter()->implode(', ') ?: null,
            'vigencia' => $designacion->fase?->nombre() ?? 'Indefinida',
            'fecha_retiro' => $designacion->fecha_retiro?->toDateString(),
            'motivo_retiro' => $designacion->motivo_retiro,
        ];
    }
}
