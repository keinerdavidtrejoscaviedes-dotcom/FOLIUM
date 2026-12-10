<?php

namespace Modules\TalentoHumano\Support;

use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Route;
use Modules\TalentoHumano\Entities\Calificacion;
use Modules\TalentoHumano\Entities\Cuestionario;
use Modules\TalentoHumano\Entities\Designacion;
use Modules\TalentoHumano\Entities\Entrevista;
use Modules\TalentoHumano\Entities\Fase;

/**
 * Panel y menú del Instructor técnico (instructor de un programa de formación, incluidos los que lideran cada ficha).
 *
 * Según el SRS v1.5 (2.2 y matriz 2.5), el instructor técnico realiza la entrevista técnica, registra su calificación de forma
 * independiente y participa en el comité de reubicación. Un instructor puede tener además la designación de Instructor de
 * Talento Humano (SRS 2.2): en ese caso el menú suma sus secciones (hojas de vida, evaluadores, validación de la selección y
 * empalmes), que la matriz AccesoTH solo habilita a quien tiene esa designación.
 */
class PanelInstructor
{
    /**
     * Secciones del menú del instructor técnico, agrupadas. Cada una se muestra solo si la matriz AccesoTH la habilita.
     */
    public static function secciones(User $user): array
    {
        $fase = Fase::actual();

        $grupos = [
            'Mis entrevistas' => [
                // HU-041A, HU-041B, HU-042B
                ['icono' => 'fa-comments', 'titulo' => 'Mis entrevistas', 'texto' => 'Los aspirantes que tienes asignados y su calificación.',
                    'seccion' => 'entrevistas', 'ruta' => 'talentohumano.entrevistas.index'],
                // HU-040A, HU-040B
                ['icono' => 'fa-list-check', 'titulo' => 'Mi formato de entrevista', 'texto' => 'Tus preguntas de la entrevista técnica con su puntaje.',
                    'seccion' => 'formato_tecnico', 'ruta' => 'talentohumano.entrevistas.formato'],
            ],
            // Solo con la designación de Instructor de Talento Humano (matriz 2.5): el técnico no ve estas secciones
            'Instructor de Talento Humano' => [
                ['icono' => 'fa-file-signature', 'titulo' => 'Postulaciones', 'texto' => 'Revisa a los aspirantes y analiza sus hojas de vida.',
                    'seccion' => 'postulaciones', 'ruta' => 'talentohumano.postulaciones.index'],
                ['icono' => 'fa-user-tie', 'titulo' => 'Evaluadores de la convocatoria', 'texto' => 'Instructores y psicólogos que apoyarán las entrevistas de la fase.',
                    'seccion' => 'evaluadores', 'ruta' => 'talentohumano.evaluadores.actual'],
                ['icono' => 'fa-user-check', 'titulo' => 'Aprobaciones pendientes', 'texto' => 'Valida la selección de cada cargo y consulta el acta de seleccionados.',
                    'seccion' => 'seleccion', 'ruta' => 'talentohumano.seleccion.index'],
                ['icono' => 'fa-handshake', 'titulo' => 'Empalmes', 'texto' => 'Acta de recibimiento, inventario del cargo y firmas digitales.',
                    'seccion' => 'empalmes', 'ruta' => 'talentohumano.empalmes.index'],
            ],
            'Proceso de selección' => [
                // HU-037C: el integrante del comité consulta el caso, sin registrar la decisión
                ['icono' => 'fa-arrows-rotate', 'titulo' => 'Comité de reubicación', 'texto' => 'Consulta los casos de los aprendices que no quedaron en ninguna de sus opciones.',
                    'seccion' => 'reubicaciones', 'ruta' => 'talentohumano.seleccion.reubicaciones'],
                // Solo consulta: el Gestor elabora el cronograma y la convocatoria
                ['icono' => 'fa-calendar-days', 'titulo' => 'Cronograma de la fase', 'texto' => 'Las fechas de cada etapa del proceso de selección.',
                    'seccion' => 'acompanamiento', 'url' => $fase && Route::has('talentohumano.fases.cronograma.edit') ? route('talentohumano.fases.cronograma.edit', $fase->id) : null],
                ['icono' => 'fa-bullhorn', 'titulo' => 'Convocatoria de la fase', 'texto' => 'Los cargos ofrecidos y sus requisitos.',
                    'seccion' => 'acompanamiento', 'url' => $fase && Route::has('talentohumano.fases.convocatoria.edit') ? route('talentohumano.fases.convocatoria.edit', $fase->id) : null],
                // HU-057C: firma del acta como instructor del área
                ['icono' => 'fa-file-signature', 'titulo' => 'Actas por firmar', 'texto' => 'Actas de recibimiento que firmas como instructor del área.',
                    'ruta' => 'talentohumano.actas-firma.index', 'contador' => 'actas'],
            ],
            'Consulta' => [
                ['icono' => 'fa-book-open', 'titulo' => 'Catálogo de cargos', 'texto' => 'Rol, actividades, responsabilidades y requisitos de cada cargo.',
                    'seccion' => 'catalogo', 'ruta' => 'talentohumano.catalogo.index'],
                // HU-058D, HU-062C: solo consulta
                ['icono' => 'fa-layer-group', 'titulo' => 'Niveles y áreas', 'texto' => 'Niveles jerárquicos y áreas funcionales de los cargos.',
                    'seccion' => 'parametros', 'ruta' => 'talentohumano.parametros.consulta'],
            ],
        ];

        return collect($grupos)
            ->map(fn ($secciones) => collect($secciones)
                ->filter(fn ($s) => !isset($s['seccion']) || AccesoTH::puede($user, $s['seccion']))
                ->map(function ($s) {
                    $s['url'] ??= isset($s['ruta']) && Route::has($s['ruta']) ? route($s['ruta']) : null;

                    return $s;
                })
                ->filter(fn ($s) => $s['url'])
                ->values()
                ->all())
            ->filter()
            ->all();
    }

    /**
     * Título de la tarjeta del menú según las designaciones vigentes: Instructor técnico, Instructor de Talento Humano o ambas.
     */
    public static function titulo(User $user): string
    {
        $tipos = $user->person_id ? Designacion::where('person_id', $user->person_id)->whereNull('fecha_retiro')->pluck('tipo')->all() : [];
        $tecnico = in_array('instructor_tecnico', $tipos);
        $th = in_array('instructor_th', $tipos);

        return match (true) {
            $tecnico && $th => 'Instructor técnico y de TH',
            $th => 'Instructor de TH',
            $tecnico => 'Instructor técnico',
            default => 'Instructor',
        };
    }

    /**
     * Etiquetas de la tarjeta del menú: los programas de las designaciones de Instructor técnico y, si la tiene, la de
     * Instructor de Talento Humano.
     */
    public static function etiquetas(User $user): Collection
    {
        $designaciones = $user->person_id
            ? Designacion::where('person_id', $user->person_id)->whereIn('tipo', ['instructor_tecnico', 'instructor_th'])->whereNull('fecha_retiro')
                ->with('program')->get()
            : collect();

        $etiquetas = $designaciones->map(fn ($d) => $d->tipo === 'instructor_th' ? 'Instructor de Talento Humano' : ($d->program->name ?? 'Instructor técnico'));

        return $etiquetas->isEmpty() ? collect(['Instructor']) : $etiquetas->unique()->values();
    }

    /**
     * Datos del panel: entrevistas asignadas, formato técnico, comité, actas por firmar y fase actual.
     */
    public static function datos(User $user): array
    {
        $personId = $user->person_id;
        $fase = Fase::actual();

        // HU-042B: solo las entrevistas en las que el instructor es evaluador, de procesos que no han terminado
        $entrevistas = $personId && AccesoTH::puede($user, 'entrevistas')
            ? Entrevista::whereHas('evaluadores', fn ($q) => $q->where('person_id', $personId))
                ->whereHas('convocatoria', fn ($q) => $q->where('estado', '!=', 'finalizada'))
                ->with(['postulaciones.person', 'calificaciones' => fn ($q) => $q->where('evaluador_id', $personId)])
                ->orderBy('fecha_hora')
                ->get()
            : collect();

        // Se cuenta por aspirante: una entrevista grupal tiene una calificación por cada aprendiz
        $asignados = $entrevistas->sum(fn ($e) => $e->postulaciones->count());
        $calificados = $entrevistas->sum(fn ($e) => $e->postulaciones->filter(fn ($p) => $e->calificaciones->contains('postulacion_id', $p->id))->count());

        $proximas = $entrevistas->map(function ($e) {
            $pendiente = $e->postulaciones->first(fn ($p) => !$e->calificaciones->contains('postulacion_id', $p->id));

            return [
                'entrevista' => $e,
                'aspirantes' => $e->postulaciones->count(),
                'calificados' => $e->postulaciones->filter(fn ($p) => $e->calificaciones->contains('postulacion_id', $p->id))->count(),
                'url' => $pendiente && Route::has('talentohumano.entrevistas.calificar')
                    ? route('talentohumano.entrevistas.calificar', [$e->id, $pendiente->id])
                    : route('talentohumano.entrevistas.index'),
                'pendiente' => (bool) $pendiente,
            ];
        })->sortBy(fn ($p) => [$p['pendiente'] ? 0 : 1, $p['entrevista']->fecha_hora?->timestamp ?? PHP_INT_MAX])->take(5)->values();

        // HU-040A: formato técnico vigente del propio evaluador (solo consulta: no se crea desde el panel)
        $formato = $personId && AccesoTH::puede($user, 'formato_tecnico')
            ? Cuestionario::with('preguntas')->where('autor_id', $personId)->where('tipo', 'entrevista_tecnica')
                ->whereIn('estado', ['vigente', 'borrador'])->orderByDesc('version')->first()
            : null;

        // HU-037C: casos del comité que el integrante puede consultar
        $comite = null;
        if (AccesoTH::puede($user, 'reubicaciones') && ($convocatoria = ComiteReubicacion::convocatoria())) {
            $comite = ComiteReubicacion::pendientes($convocatoria)->count();
        }

        // Cargos activados de la fase que el instructor técnico acompaña (los vincula el Administrador en Designaciones)
        $misCargos = $personId && $fase
            ? \Modules\TalentoHumano\Entities\CargoActivado::with('cargo.area')
                ->where('fase_id', $fase->id)
                ->whereIn('id', \Illuminate\Support\Facades\DB::table('th_designacion_cargos as dc')
                    ->join('th_designaciones as d', 'd.id', '=', 'dc.designacion_id')
                    ->where('d.person_id', $personId)->where('d.tipo', 'instructor_tecnico')
                    ->whereNull('d.fecha_retiro')->whereNull('d.deleted_at')
                    ->select('dc.cargo_activado_id'))
                ->get()->sortBy(fn ($c) => $c->cargo?->nombre)->values()
            : collect();

        return [
            'fase' => $fase,
            'misCargos' => $misCargos,
            'asignados' => $asignados,
            'calificados' => $calificados,
            'porCalificar' => $asignados - $calificados,
            'proximas' => $proximas,
            'formato' => $formato,
            'formatoPreguntas' => $formato?->preguntas->count() ?? 0,
            'formatoPuntaje' => $formato?->preguntas->sum('puntaje_maximo') ?? 0,
            'formatoUsado' => $formato ? Calificacion::where('cuestionario_id', $formato->id)->exists() : false,
            'comite' => $comite,
            'actasPorFirmar' => ActaRecibimiento::sinMiFirma($personId)->count(),
        ];
    }
}
