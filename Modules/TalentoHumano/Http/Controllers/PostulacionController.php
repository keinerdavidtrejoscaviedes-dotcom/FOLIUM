<?php

namespace Modules\TalentoHumano\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Modules\TalentoHumano\Entities\Postulacion;
use Modules\TalentoHumano\Entities\AnalisisHv;
use Modules\TalentoHumano\Entities\Convocatoria;
use Modules\TalentoHumano\Entities\Fase;
use Modules\TalentoHumano\Entities\Cargo;
use Modules\SICA\Entities\Course;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Modules\TalentoHumano\Entities\PostulacionDocumento;
use Modules\TalentoHumano\Entities\PostulacionOpcion;
use Modules\TalentoHumano\Support\AccesoTH;
use Modules\TalentoHumano\Support\PruebaVencida;
use Modules\TalentoHumano\Support\Auditoria;

class PostulacionController extends Controller
{
    /**
     * Listado de postulaciones para revisión y análisis de hojas de vida (HU-024).
     */
    public function index(Request $request)
    {
        // Bloque 1: Convocatoria activa o más reciente
        $convocatoria = $this->obtenerConvocatoriaActiva();
        $convocatoriaId = $convocatoria ? $convocatoria->id : null;
        // HU-047 esc. 3: los que dejaron vencer el plazo de la prueba aparecen ya como «No evaluado»
        if ($convocatoria instanceof Convocatoria && $convocatoria->estado !== 'borrador') {
            PruebaVencida::sincronizar($convocatoria);
        }

        // Bloque 2: Filtrar postulaciones por criterios (nombre, ficha, cargo, estado)
        // El Gestor no ve puntajes ni el orden por puntaje: revelaría el resultado de la evaluación (HU-032, SRS 2.6)
        $verResultados = $this->puedeVerResultados(auth()->user());
        $postulaciones = $this->filtrarPostulaciones($request, $convocatoriaId, $verResultados);

        // Bloque 3: Calcular métricas generales de postulación
        $metricas = $this->calcularMetricasConvocatoria($convocatoriaId);

        // Bloque 4: Opciones de filtrado (fichas y cargos)
        $opcionesFiltro = $this->obtenerOpcionesFiltros($convocatoriaId);

        return view('talentohumano::postulaciones.index', array_merge([
            'convocatoria' => $convocatoria,
            'postulaciones' => $postulaciones,
            'verResultados' => $verResultados,
        ], $metricas, $opcionesFiltro));
    }

    /**
     * Muestra la ficha completa del aspirante (Mockup INS-05).
     */
    public function show($id)
    {
        $postulacion = Postulacion::with([
            'person',
            'course.program',
            'opciones.convocatoriaCargo.cargoActivado.cargo',
            'documentos',
            'analisisHv.evaluador',
            'convocatoria.fase',
        ])->findOrFail($id);
        // El evaluador asignado y quien solo supervisa (el Administrador, HU-013A) consultan sin registrar el concepto
        $soloConsulta = $this->exigirAspiranteAsignado($postulacion) || !AccesoTH::puedeModificar(auth()->user(), 'postulaciones');
        $this->verificarFaseDelGestor($postulacion);

        $user = auth()->user();
        $esInstructor = $user->roles->contains(fn ($r) => in_array($r->slug, ['talentohumano.instructor', 'talentohumano.admin']));

        // Resultados de la prueba y de las entrevistas: Líder, Instructor de TH y Administrador; el Gestor no los ve (SRS 2.6)
        $designaciones = AccesoTH::designaciones($user);
        $verResultados = $this->puedeVerResultados($user);
        $designacion = match (true) {
            in_array('lider_estrategia', $designaciones) => 'Líder de la estrategia',
            in_array('instructor_th', $designaciones) => 'Instructor de Talento Humano',
            default => 'Administrador',
        };

        return view('talentohumano::postulaciones.show', [
            'postulacion' => $postulacion,
            'esInstructor' => $esInstructor,
            'verResultados' => $verResultados,
            'designacion' => $designacion,
            'pruebaPsicotecnica' => $verResultados ? $this->prepararPruebaPsicotecnica($postulacion) : null,
            'entrevistas' => $verResultados ? $this->prepararEvaluacionesEntrevista($postulacion) : null,
            // HU-032 esc. 1 y HU-025B esc. 2: el Gestor ve si presentó la prueba y sus entrevistas, sin resultados
            'seguimiento' => $verResultados ? null : $this->seguimientoSinResultados($postulacion),
            'analisisHabilitado' => (bool) $postulacion->convocatoria?->estaCerrada(),
            'soloConsulta' => $soloConsulta,
        ]);
    }

    /**
     * Un evaluador (instructor o psicólogo) que no analiza hojas de vida solo ve la ficha y los documentos de los aspirantes
     * que tiene asignados en una entrevista, y solo mientras el proceso no haya terminado (HU-042B esc. 1, 2 y 4).
     * Devuelve true cuando la consulta es de solo lectura.
     */
    private function exigirAspiranteAsignado(Postulacion $postulacion): bool
    {
        $user = auth()->user();
        if (AccesoTH::puede($user, 'postulaciones')) {
            return false;
        }

        $asignado = DB::table('th_entrevista_evaluadores as ee')
            ->join('th_entrevistas as e', 'e.id', '=', 'ee.entrevista_id')
            ->join('th_entrevista_aspirantes as ea', 'ea.entrevista_id', '=', 'e.id')
            ->where('ee.person_id', $user->person_id)->where('ea.postulacion_id', $postulacion->id)->whereNull('e.deleted_at')
            ->exists();

        if (!$asignado || $postulacion->convocatoria?->estado === 'finalizada') {
            Auditoria::registrarIntentoDenegado(request());
            abort(403, 'No tiene permisos para realizar esta acción');
        }

        return true;
    }

    /**
     * Estado de la prueba (sin puntaje ni respuestas) y entrevistas programadas (sin calificaciones ni observaciones).
     */
    private function seguimientoSinResultados(Postulacion $postulacion): array
    {
        $prueba = DB::table('th_aplicaciones_prueba')->where('postulacion_id', $postulacion->id)->latest('id')->first(['estado', 'fecha_limite', 'fecha_presentacion']);
        $estado = match (true) {
            $prueba?->estado === 'presentada' => 'presentada',
            $prueba?->estado === 'no_evaluado', $postulacion->estado === 'no_evaluado' => 'no_evaluado',
            (bool) $prueba => 'pendiente',
            default => 'sin_habilitar',
        };

        return [
            'prueba' => $estado,
            'presentada_el' => $prueba?->fecha_presentacion ? \Illuminate\Support\Carbon::parse($prueba->fecha_presentacion)->format('d/m/Y') : null,
            'plazo' => $prueba?->fecha_limite ? \Illuminate\Support\Carbon::parse($prueba->fecha_limite)->format('d/m/Y') : null,
            'entrevistas' => DB::table('th_entrevistas as e')->join('th_entrevista_aspirantes as a', 'a.entrevista_id', '=', 'e.id')
                ->where('a.postulacion_id', $postulacion->id)->whereNull('e.deleted_at')->orderBy('e.fecha_hora')
                ->get(['e.tipo', 'e.modalidad', 'e.fecha_hora', 'e.lugar'])
                ->map(fn ($e) => (object) [
                    'tipo' => $e->tipo === 'psicologica' ? 'Psicológica' : 'Técnica',
                    'modalidad' => $e->modalidad === 'grupal' ? 'Grupal' : 'Individual',
                    'cuando' => \Illuminate\Support\Carbon::parse($e->fecha_hora)->locale('es')->translatedFormat('j \d\e F \d\e Y · g:i a'),
                    'lugar' => $e->lugar,
                ]),
        ];
    }

    /**
     * HU-032 esc. 4: el Gestor de TH solo opera la convocatoria de su fase (la fase actual). El Administrador,
     * el Líder y el Instructor de TH consultan cualquiera.
     */
    private function verificarFaseDelGestor(Postulacion $postulacion): void
    {
        $user = auth()->user();
        $supervisa = AccesoTH::esAdministrador($user) || array_intersect(['lider_estrategia', 'instructor_th'], AccesoTH::designaciones($user));

        if (!$supervisa && $postulacion->convocatoria?->fase_id != \Modules\TalentoHumano\Entities\Fase::actual()?->id) {
            Auditoria::registrarIntentoDenegado(request());
            abort(403, 'No tiene permisos para realizar esta acción');
        }
    }

    /**
     * Descarga un documento o una propuesta de trabajo de la postulación (almacenamiento privado).
     */
    public function documento(Request $request, $id, $documento)
    {
        $this->exigirAspiranteAsignado(Postulacion::with('convocatoria')->findOrFail($id));
        $registro = $request->query('tipo') === 'propuesta'
            ? PostulacionOpcion::where('postulacion_id', $id)->findOrFail($documento)
            : PostulacionDocumento::where('postulacion_id', $id)->findOrFail($documento);
        $ruta = $registro instanceof PostulacionOpcion ? $registro->propuesta_trabajo : $registro->ruta_archivo;
        abort_unless($ruta && Storage::disk('local')->exists($ruta), 404);

        return Storage::disk('local')->download($ruta, $registro instanceof PostulacionOpcion
            ? 'propuesta-' . $registro->preferencia . '.' . pathinfo($ruta, PATHINFO_EXTENSION)
            : $registro->nombre_original);
    }

    /**
     * Guarda o actualiza el concepto de análisis de la hoja de vida (HU-024 · RF-006).
     */
    public function guardarAnalisis(Request $request, $id)
    {
        $request->validate([
            'formacion' => 'required|string|min:5',
            'habilidades' => 'required|string|min:5',
            'afinidades' => 'nullable|array',
            'observaciones' => 'nullable|string',
        ], [
            'formacion.required' => 'Describa la formación del postulante.',
            'formacion.min' => 'La formación debe tener al menos 5 caracteres.',
            'habilidades.required' => 'Describa las habilidades del postulante.',
            'habilidades.min' => 'Las habilidades deben tener al menos 5 caracteres.',
        ]);

        $postulacion = Postulacion::with(['opciones.convocatoriaCargo.cargoActivado.cargo', 'convocatoria'])->findOrFail($id);
        $this->verificarFaseDelGestor($postulacion);

        // HU-024A esc. 2: el análisis se hace con la convocatoria cerrada (RN-004)
        if (!$postulacion->convocatoria?->estaCerrada()) {
            return back()->with('error', 'El análisis de hojas de vida se habilita al cerrar la convocatoria.');
        }
        // Publicada el acta de seleccionados, el concepto ya sustentó la selección y no cambia
        if ($postulacion->convocatoria->estado === 'finalizada') {
            return back()->with('error', 'El proceso de selección terminó: el concepto de la hoja de vida no se puede modificar.');
        }
        $evaluadorId = AccesoTH::personaQueRegistra();

        // Un solo concepto por postulante: si otro analista ya lo registró, no se sobrescribe
        $previo = AnalisisHv::with('evaluador')->where('postulacion_id', $postulacion->id)->first();
        if ($previo && (int) $previo->evaluador_id !== (int) $evaluadorId) {
            Auditoria::registrarIntentoDenegado($request);

            return back()->with('error', 'Esta hoja de vida ya fue analizada por ' . trim(($previo->evaluador->first_name ?? '') . ' ' . ($previo->evaluador->first_last_name ?? '')) . '; no se puede registrar otro concepto.');
        }

        // Bloque: Construcción de afinidad estructurada
        $afinidadFinal = $this->procesarTextoAfinidades($request, $postulacion);

        $analisis = AnalisisHv::updateOrCreate(
            ['postulacion_id' => $postulacion->id],
            [
                'evaluador_id' => $evaluadorId,
                'formacion' => $request->formacion,
                'habilidades' => $request->habilidades,
                'afinidad' => $afinidadFinal,
                'observaciones' => $request->observaciones,
            ]
        );

        Auditoria::registrar('analisis_hv_guardado', $analisis, [], [
            'aspirante' => trim(optional($postulacion->person)->first_name . ' ' . optional($postulacion->person)->first_last_name),
            'formacion' => $request->formacion, 'habilidades' => $request->habilidades, 'observaciones' => $request->observaciones,
        ]);
        [, $designacion] = Auditoria::origen('analisis_hv_guardado');

        return back()->with('success', "Concepto guardado con tu designación {$designacion}.");
    }

    // =========================================================================
    // FUNCIONES DE APOYO Y MODULARIZACIÓN POR BLOQUES
    // =========================================================================

    /**
     * Obtiene la convocatoria activa o más reciente en curso.
     */
    private function obtenerConvocatoriaActiva(): ?Convocatoria
    {
        return Convocatoria::with('fase')
            ->whereIn('estado', ['publicada', 'cerrada', 'finalizada', 'borrador'])
            ->orderByDesc('id')
            ->first();
    }

    /**
     * Filtra las postulaciones según los parámetros de búsqueda del usuario.
     */
    private function filtrarPostulaciones(Request $request, ?int $convocatoriaId, bool $porPuntaje)
    {
        $query = Postulacion::with([
            'person',
            'course.program',
            'opciones.convocatoriaCargo.cargoActivado.cargo',
            'documentos',
            'analisisHv.evaluador',
        ]);

        if ($convocatoriaId) {
            $query->where('convocatoria_id', $convocatoriaId);
        }

        // Filtro por búsqueda de nombre o documento
        if ($buscar = $request->query('buscar')) {
            $query->whereHas('person', function ($q) use ($buscar) {
                $q->where('first_name', 'like', "%{$buscar}%")
                  ->orWhere('first_last_name', 'like', "%{$buscar}%")
                  ->orWhere('second_last_name', 'like', "%{$buscar}%")
                  ->orWhere('document_number', 'like', "%{$buscar}%");
            });
        }

        // Filtro por ficha
        if ($courseId = $request->query('course_id')) {
            $query->where('course_id', $courseId);
        }

        // Filtro por estado de análisis
        if ($request->query('estado_analisis') === 'analizadas') {
            $query->has('analisisHv');
        } elseif ($request->query('estado_analisis') === 'pendientes') {
            $query->doesntHave('analisisHv');
        }

        // Filtro por cargo (en opciones)
        if ($cargoId = $request->query('cargo_id')) {
            $query->whereHas('opciones.convocatoriaCargo.cargoActivado', function ($q) use ($cargoId) {
                $q->where('cargo_id', $cargoId);
            });
        }

        return $porPuntaje ? $query->orderByDesc('puntaje_total')->get() : $query->orderBy('id')->get();
    }

    /**
     * Resultados de la prueba y de las entrevistas: Líder, Instructor de TH y Administrador; el Gestor no los ve (SRS 2.6).
     */
    private function puedeVerResultados($user): bool
    {
        return AccesoTH::esAdministrador($user) || (bool) array_intersect(['lider_estrategia', 'instructor_th'], AccesoTH::designaciones($user));
    }

    /**
     * Calcula los contadores y promedios estadísticos de la convocatoria.
     */
    private function calcularMetricasConvocatoria(?int $convocatoriaId): array
    {
        if (!$convocatoriaId) {
            return [
                'totalPostulados' => 0,
                'totalAnalizadas' => 0,
                'totalPendientes' => 0,
                'promedioPuntaje' => 0,
            ];
        }

        $totalPostulados = Postulacion::where('convocatoria_id', $convocatoriaId)->count();
        $totalAnalizadas = Postulacion::where('convocatoria_id', $convocatoriaId)->has('analisisHv')->count();
        $totalPendientes = $totalPostulados - $totalAnalizadas;
        $promedioPuntaje = Postulacion::where('convocatoria_id', $convocatoriaId)->whereNotNull('puntaje_total')->avg('puntaje_total') ?: 0;

        return [
            'totalPostulados' => $totalPostulados,
            'totalAnalizadas' => $totalAnalizadas,
            'totalPendientes' => $totalPendientes,
            'promedioPuntaje' => $promedioPuntaje,
        ];
    }

    /**
     * Obtiene los conjuntos de datos para poblar los filtros de búsqueda.
     */
    private function obtenerOpcionesFiltros(?int $convocatoriaId): array
    {
        // Solo los cargos ofrecidos en la convocatoria, no todo el catálogo
        $cargosConvocatoria = DB::table('th_convocatoria_cargos as cc')
            ->join('th_cargos_activados as ca', 'ca.id', '=', 'cc.cargo_activado_id')
            ->where('cc.convocatoria_id', $convocatoriaId)->pluck('ca.cargo_id');

        return [
            'fichas' => Course::whereIn('id', Postulacion::pluck('course_id')->unique())->with('program')->get(),
            'cargos' => Cargo::whereIn('id', $cargosConvocatoria)->with('area:id,nombre')->orderBy('nombre')->get(),
        ];
    }

    /**
     * Resultado de la prueba psicotécnica presentada, con el puntaje de cada pregunta (RF-007).
     */
    private function prepararPruebaPsicotecnica(Postulacion $postulacion): ?array
    {
        $aplicacion = DB::table('th_aplicaciones_prueba')->where('postulacion_id', $postulacion->id)->latest('id')->first();
        if (!$aplicacion) {
            return null;
        }

        $preguntas = DB::table('th_cuestionario_preguntas as p')
            ->leftJoin('th_respuestas_prueba as r', fn ($j) => $j->on('r.pregunta_id', '=', 'p.id')->where('r.aplicacion_id', $aplicacion->id))
            ->where('p.cuestionario_id', $aplicacion->cuestionario_id)->orderBy('p.orden')
            ->get(['p.enunciado', 'p.tipo', 'p.puntaje_maximo', 'r.puntaje', 'r.respuesta']);

        // Si es el test de personalidad (40 afirmaciones de escala) presentado, se arma el perfil
        $esPersonalidad = DB::table('th_cuestionarios')->where('id', $aplicacion->cuestionario_id)->value('titulo') === \Modules\TalentoHumano\Services\CuestionarioService::TITULO_PERSONALIDAD
            && $preguntas->count() === \Modules\TalentoHumano\Support\PerfilPersonalidad::PREGUNTAS && $preguntas->every(fn ($p) => $p->tipo === 'escala');
        $perfil = $esPersonalidad && $aplicacion->estado === 'presentada'
            ? \Modules\TalentoHumano\Support\PerfilPersonalidad::calcular($preguntas->pluck('respuesta')->all())
            : null;

        return [
            'perfil' => $perfil,
            'estado' => $aplicacion->estado,
            'puntaje' => $aplicacion->puntaje !== null ? (float) $aplicacion->puntaje : null,
            'maximo' => (float) $preguntas->where('tipo', '!=', 'abierta')->sum('puntaje_maximo'),
            'fecha' => $aplicacion->fecha_presentacion ? \Illuminate\Support\Carbon::parse($aplicacion->fecha_presentacion)->format('d/m/Y') : null,
            'preguntas' => $preguntas,
        ];
    }

    /**
     * Calificaciones de cada evaluador en las entrevistas técnica y psicológica (RF-009).
     */
    private function prepararEvaluacionesEntrevista(Postulacion $postulacion): array
    {
        $evaluaciones = DB::table('th_calificaciones as c')
            ->join('th_entrevistas as e', 'e.id', '=', 'c.entrevista_id')
            ->leftJoin('people as p', 'p.id', '=', 'c.evaluador_id')
            ->where('c.postulacion_id', $postulacion->id)
            ->orderBy('e.fecha_hora')
            ->selectRaw("TRIM(CONCAT_WS(' ', p.first_name, p.first_last_name)) as evaluador, e.tipo, e.modalidad, c.puntaje, c.concepto, c.observaciones")
            ->get();

        return [
            'puntaje' => $evaluaciones->isNotEmpty() ? round($evaluaciones->avg('puntaje'), 2) : null,
            'evaluaciones' => $evaluaciones->map(fn ($e) => [
                'evaluador' => $e->evaluador ?: 'Evaluador',
                'rol' => ($e->tipo === 'psicologica' ? 'psicológica' : 'técnica') . ' ' . $e->modalidad,
                'puntaje' => (float) $e->puntaje,
                'comentarios' => $e->observaciones,
            ])->all(),
        ];
    }

    /**
     * Procesa la cadena consolidada de afinidades según opciones postuladas.
     */
    private function procesarTextoAfinidades(Request $request, Postulacion $postulacion): ?string
    {
        if (!$request->has('afinidades')) {
            return null;
        }

        $afinidadesTexto = [];
        foreach ($postulacion->opciones as $op) {
            $cargoNom = $op->cargo_nombre;
            $nivel = $request->input("afinidades.{$op->id}", 'Media');
            $afinidadesTexto[] = "{$op->preferencia}. {$cargoNom} · {$nivel}";
        }

        return !empty($afinidadesTexto) ? implode(' | ', $afinidadesTexto) : null;
    }
}
