<?php

namespace Modules\TalentoHumano\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Modules\TalentoHumano\Entities\Empalme;
use Modules\TalentoHumano\Entities\InventarioEmpalme;
use Modules\TalentoHumano\Entities\PlantillaActa;
use Modules\TalentoHumano\Entities\Acta;
use Modules\TalentoHumano\Entities\Firma;
use Modules\TalentoHumano\Entities\Fase;
use Modules\SICA\Entities\Person;
use Illuminate\Support\Facades\DB;
use Modules\TalentoHumano\Support\AccesoTH;
use Modules\TalentoHumano\Support\ActaRecibimiento;
use Modules\TalentoHumano\Support\Auditoria;
use Modules\TalentoHumano\Support\GestionAsignaciones;

class EmpalmeController extends Controller
{
    /**
     * Bandeja principal de empalmes (RF-013).
     */
    public function index(Request $request)
    {
        $fase = $this->resolverFaseActiva();
        $faseId = $fase ? $fase->id : null;

        // Bloque 1: Filtrar empalmes según criterios
        $empalmes = $this->filtrarEmpalmes($request, $faseId);

        // Bloque 2: Calcular métricas e indicadores de la fase
        $metricas = $this->calcularMetricasEmpalmes($faseId);

        return view('talentohumano::empalmes.index', array_merge([
            'empalmes' => $empalmes,
            'fase' => $fase,
        ], $metricas));
    }

    /**
     * Ficha de detalle del empalme, inventario y firmas (RF-013 / RN-061).
     */
    public function show($id)
    {
        $empalme = Empalme::with([
            'fase',
            'cargo',
            'cargoReceptor',
            'participantes.asignacion.person',
            'inventarios',
            'acta.firmas.person',
            'vistoBuenoPor',
        ])->findOrFail($id);

        $saliente = $empalme->participantes->firstWhere('papel', 'saliente');
        $receptor = $empalme->participantes->firstWhere('papel', 'receptor');

        $acta = $empalme->acta;
        $firmas = $acta ? $acta->firmas : collect();

        $user = auth()->user();
        $personId = $user->person_id ?? 1;

        // HU-057C: instructor del área y jefe inmediato que exige la plantilla; firma aquí solo quien está designado
        $externos = $acta ? ActaRecibimiento::firmantesExternos($empalme) : [];
        $miRolExterno = $acta ? ActaRecibimiento::rolExterno($empalme, $personId) : null;
        $aprendicesFirmantes = ActaRecibimiento::aprendicesFirmantes($empalme);

        return view('talentohumano::empalmes.show', compact(
            'empalme',
            'saliente',
            'receptor',
            'acta',
            'firmas',
            'externos',
            'miRolExterno',
            'aprendicesFirmantes'
        ));
    }

    /**
     * Alterna la verificación de un ítem de inventario.
     */
    public function toggleItem($empalmeId, $itemId)
    {
        if ($bloqueo = ActaRecibimiento::inventarioBloqueado(Empalme::with('acta')->findOrFail($empalmeId))) {
            return request()->ajax() || request()->wantsJson()
                ? response()->json(['success' => false, 'message' => $bloqueo], 422)
                : back()->with('error', $bloqueo);
        }

        $item = InventarioEmpalme::where('empalme_id', $empalmeId)->findOrFail($itemId);
        $item->verificado = !$item->verificado;
        $item->save();
        Auditoria::registrar('inventario_verificado', $item, ['verificado' => !$item->verificado], ['verificado' => $item->verificado, 'item' => $item->item]);

        if (request()->ajax() || request()->wantsJson()) {
            return response()->json([
                'success' => true,
                'verificado' => $item->verificado,
            ]);
        }

        return back()->with('success', "Ítem «{$item->item}» actualizado.");
    }

    /**
     * Agrega un nuevo ítem al inventario del empalme.
     */
    public function agregarItem(Request $request, $empalmeId)
    {
        $empalme = Empalme::with('acta')->findOrFail($empalmeId);
        if ($bloqueo = ActaRecibimiento::inventarioBloqueado($empalme)) {
            return back()->with('error', $bloqueo);
        }

        $request->validate([
            'item' => 'required|string|max:255',
            'cantidad' => 'required|integer|min:1',
            // HU-061B: solo los estados activos de la plantilla del acta
            'estado' => ['required', 'string', Rule::in(PlantillaActa::estadosInventario(ActaRecibimiento::plantilla($empalme)))],
            'novedad' => 'nullable|string',
        ], [
            'estado.in' => 'Seleccione un estado de la lista',
        ]);

        $item = InventarioEmpalme::create([
            'empalme_id' => $empalme->id,
            'item' => $request->item,
            'cantidad' => $request->cantidad,
            'estado' => $request->estado,
            // Un ítem nuevo no está verificado: lo debe revisar quien recibe el cargo (HU-052 esc. 2)
            'verificado' => false,
            'novedad' => $request->novedad,
        ]);

        if ($empalme->acta && !empty($empalme->acta->contenido['inventario_verificado'])) {
            $empalme->acta->update(['contenido' => array_merge($empalme->acta->contenido, ['inventario_verificado' => null])]);
        }

        Auditoria::registrar('inventario_agregado', $item, [], $item->only(['item', 'cantidad', 'estado', 'novedad']) + ['empalme' => (int) $empalmeId]);

        return back()->with('success', 'Elemento agregado al inventario de entrega.');
    }

    /**
     * Registra la firma digital del acta de recibimiento (RF-013).
     */
    public function firmarActa(Request $request, $empalmeId)
    {
        $empalme = Empalme::with(['acta', 'cargo', 'participantes.asignacion'])->findOrFail($empalmeId);

        // HU-057C: firman el instructor del área y el jefe inmediato, cada uno desde su propia cuenta
        $resultado = ActaRecibimiento::firmarExterno($empalme, (int) auth()->user()->person_id);
        if (!$resultado) {
            Auditoria::registrarIntentoDenegado($request);
            abort(403, 'Esta acta la firman el instructor del área y el jefe inmediato del cargo desde su propia cuenta.');
        }

        return back()->with(...$resultado);
    }

    /**
     * Otorga el visto bueno del Gestor de Talento Humano (RF-013, HU-030).
     */
    public function vistoBueno(Request $request, $empalmeId)
    {
        // HU-030 esc. 7: el visto bueno es solo del Gestor de Talento Humano; el Administrador y el Instructor de TH no lo dan
        if (!in_array('gestor', AccesoTH::funciones(auth()->user()))) {
            Auditoria::registrarIntentoDenegado($request);
            abort(403, 'No tiene permisos para realizar esta acción');
        }

        $empalme = Empalme::with(['acta', 'participantes.asignacion'])->findOrFail($empalmeId);
        $personId = auth()->user()->person_id ?? 1;

        // El visto bueno se da una sola vez: no se sobrescriben quién lo dio ni la fecha
        if ($empalme->estado === 'cerrado') {
            return back()->with('info', 'Este empalme ya tiene visto bueno' . ($empalme->fecha_visto_bueno ? ' desde el ' . $empalme->fecha_visto_bueno->format('d/m/Y') : '') . '.');
        }

        // RN-024 y RN-027: el empalme cierra con el acta firmada y el Formulario de Satisfacción de ambos aprendices
        if ($empalme->acta?->estado !== 'firmada') {
            $faltan = ActaRecibimiento::firmasPendientes($empalme);

            return back()->with('error', 'El acta de recibimiento aún no tiene todas las firmas.' . ($faltan ? ' Faltan: ' . implode(', ', $faltan) . '.' : ''));
        }
        if (!ActaRecibimiento::satisfaccionCompleta($empalme)) {
            return back()->with('error', 'Los aprendices aún no diligencian el Formulario de Satisfacción del Empalme. Falta: '
                . ActaRecibimiento::nombres(ActaRecibimiento::sinSatisfaccion($empalme)) . '.');
        }
        // HU-030 esc. 4: sin saliente, el inventario es inicial y debe estar validado por el Gestor (HU-033)
        if ($empalme->participantes->where('papel', 'saliente')->isEmpty() && empty($empalme->acta->contenido['inventario_validado'])) {
            return back()->with('error', 'Falta validar el inventario inicial del cargo.');
        }

        DB::transaction(function () use ($empalme, $personId) {
            $empalme->update([
                'estado' => 'cerrado',
                'visto_bueno_por' => $personId,
                'fecha_visto_bueno' => now(),
            ]);

            // HU-055, esc. 2: el receptor queda vinculado y su asignación pasa a vigente (RN-028)
            $empalme->participantes->where('papel', 'receptor')->pluck('asignacion')->filter()
                ->where('estado', 'asignada')
                ->each(function ($asignacion) {
                    // La vinculación empieza el día del visto bueno, salvo que ya tuviera fecha de inicio
                    $asignacion->update(['estado' => 'vigente', 'fecha_inicio' => $asignacion->fecha_inicio ?? today()]);
                    // HU-030 esc. 6: el aprendiz del cargo Gestor de TH recibe el rol (RN-067)
                    GestionAsignaciones::sincronizarRolGestor($asignacion);
                });
        });
        Auditoria::registrar('visto_bueno_empalme', $empalme, [], ['empalme' => $empalme->id, 'cargo' => optional($empalme->cargo)->nombre]);

        return back()->with('success', 'Visto bueno registrado: el empalme quedó cerrado y la asignación de quien recibe el cargo pasó a «vigente».');
    }

    // =========================================================================
    // FUNCIONES DE APOYO Y MODULARIZACIÓN POR BLOQUES
    // =========================================================================

    /**
     * Resuelve la fase activa o más reciente para empalmes.
     */
    private function resolverFaseActiva(): ?Fase
    {
        return Fase::whereIn('estado', ['seleccion', 'empalme', 'en_curso'])->orderByDesc('numero')->first()
            ?? Fase::orderByDesc('id')->first();
    }

    /**
     * Filtra los empalmes aplicando criterios de búsqueda de texto, cargo y estado.
     */
    private function filtrarEmpalmes(Request $request, ?int $faseId)
    {
        $query = Empalme::with([
            'cargo',
            'fase',
            'participantes.asignacion.person',
            'participantes.asignacion.fase',
            'inventarios',
            'acta.firmas',
            'vistoBuenoPor'
        ]);

        if ($faseId) {
            $query->where('fase_id', $faseId);
        }

        // Filtro por estado
        if ($request->filled('estado') && $request->estado !== 'todos') {
            $query->whereIn('estado', $request->estado === 'firmado' ? ['firmado', 'cerrado'] : [$request->estado]);
        }

        // Búsqueda por cargo o aprendiz
        if ($request->filled('buscar')) {
            $buscar = $request->buscar;
            $query->where(function ($q) use ($buscar) {
                $q->whereHas('cargo', fn ($c) => $c->where('nombre', 'like', "%{$buscar}%"))
                  ->orWhereHas('participantes.asignacion.person', function ($p) use ($buscar) {
                      $p->where('first_name', 'like', "%{$buscar}%")
                        ->orWhere('first_last_name', 'like', "%{$buscar}%");
                  });
            });
        }

        // Las firmas que exige cada acta dependen de la plantilla del área y de los participantes del empalme
        return $query->orderByDesc('id')->get()->each(function (Empalme $empalme) {
            $aprendices = ActaRecibimiento::aprendicesFirmantes($empalme);
            $externos = $empalme->acta ? ActaRecibimiento::firmantesExternos($empalme) : [];
            $exigidos = array_intersect(array_keys(ActaRecibimiento::ROLES_EXTERNOS), ActaRecibimiento::firmantes($empalme));
            $firmas = $empalme->acta?->firmas ?? collect();

            $empalme->firmas_requeridas = count($aprendices) + count($exigidos);
            $empalme->firmas_hechas = $firmas->whereIn('person_id', array_keys($aprendices))->count()
                + collect($externos)->filter(fn ($externo) => $externo['firma'])->count();
        });
    }

    /**
     * Calcula métricas e indicadores de seguimiento de empalmes.
     */
    private function calcularMetricasEmpalmes(?int $faseId): array
    {
        $faseQuery = Empalme::query();
        if ($faseId) {
            $faseQuery->where('fase_id', $faseId);
        }

        $todosEmpalmes = $faseQuery->get();
        $total = $todosEmpalmes->count();
        $enCurso = $todosEmpalmes->where('estado', 'en_curso')->count();
        // Un empalme cerrado con visto bueno también tiene el acta completa
        $firmados = $todosEmpalmes->whereIn('estado', ['firmado', 'cerrado'])->count();
        $pendientes = $todosEmpalmes->where('estado', 'pendiente')->count();
        $porcentajeFirmas = $total > 0 ? round(($firmados / $total) * 100) : 0;

        return [
            'total' => $total,
            'enCurso' => $enCurso,
            'firmados' => $firmados,
            'pendientes' => $pendientes,
            'porcentajeFirmas' => $porcentajeFirmas,
        ];
    }

    /**
     * Asegura la creación del acta de recibimiento si no existe.
     */
    private function asegurarActaRecibimiento(Empalme $empalme): Acta
    {
        return ActaRecibimiento::asegurar($empalme);
    }
}
