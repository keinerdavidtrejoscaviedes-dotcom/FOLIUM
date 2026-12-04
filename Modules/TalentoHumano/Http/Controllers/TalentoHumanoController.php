<?php

namespace Modules\TalentoHumano\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Modules\TalentoHumano\Support\AccesoTH;

class TalentoHumanoController extends Controller
{
    /**
     * Secciones del módulo. Las que tienen 'seccion' se muestran según la matriz AccesoTH::PERMISOS (la misma que protege
     * sus rutas); las demás, según los roles (sufijo del slug talentohumano.*).
     */
    private const SECCIONES = [
        ['icono' => 'fa-calendar-days', 'titulo' => 'Fases', 'texto' => 'Registra la fase, elige las fichas participantes, activa los cargos y elabora el cronograma.', 'roles' => ['gestor'], 'ruta' => 'talentohumano.fases.index', 'seccion' => 'activacion'],
        ['icono' => 'fa-bullhorn', 'titulo' => 'Convocatoria y cronograma', 'texto' => 'Define las fechas de cada etapa y publica la convocatoria, desde la página de cada fase.', 'roles' => ['gestor'], 'ruta' => 'talentohumano.fases.index', 'seccion' => 'activacion'],
        ['icono' => 'fa-file-signature', 'titulo' => 'Postulaciones', 'texto' => 'Revisa a los aspirantes y analiza sus hojas de vida.', 'roles' => ['instructor', 'gestor'], 'ruta' => 'talentohumano.postulaciones.index', 'seccion' => 'postulaciones', 'oculta_al_gestor' => true],
        ['icono' => 'fa-brain', 'titulo' => 'Prueba psicotécnica', 'texto' => 'Diseña las pruebas que presentan los postulantes, con sus preguntas y puntajes.', 'roles' => ['psicologo', 'gestor'], 'ruta' => 'talentohumano.pruebas.index', 'seccion' => 'pruebas', 'oculta_al_gestor' => true],
        ['icono' => 'fa-list-check', 'titulo' => 'Mi formato de entrevista psicológica', 'texto' => 'Tus preguntas de la entrevista psicológica con su puntaje, para calificar a los aspirantes.', 'roles' => ['psicologo'], 'ruta' => 'talentohumano.formato.edit', 'seccion' => 'formato'],
        ['icono' => 'fa-user-tie', 'titulo' => 'Evaluadores de la convocatoria', 'texto' => 'Instructores y psicólogos que apoyarán las entrevistas de la fase.', 'roles' => ['instructor', 'gestor'], 'ruta' => 'talentohumano.evaluadores.actual', 'seccion' => 'evaluadores'],
        ['icono' => 'fa-comments', 'titulo' => 'Entrevistas', 'texto' => 'Programa entrevistas, asigna evaluadores y registra calificaciones.', 'roles' => ['instructor', 'psicologo', 'gestor'], 'ruta' => 'talentohumano.entrevistas.index', 'seccion' => 'entrevistas'],
        ['icono' => 'fa-user-check', 'titulo' => 'Aprobaciones pendientes', 'texto' => 'Valida la selección de cada cargo, consulta las reubicaciones y el acta de seleccionados.', 'roles' => ['instructor'], 'ruta' => 'talentohumano.seleccion.index', 'seccion' => 'seleccion'],
        ['icono' => 'fa-arrows-rotate', 'titulo' => 'Comité de reubicación', 'texto' => 'Consulta los casos de los aprendices que no quedaron en ninguna de sus opciones.', 'roles' => ['instructor', 'psicologo'], 'ruta' => 'talentohumano.seleccion.reubicaciones', 'seccion' => 'reubicaciones'],
        ['icono' => 'fa-handshake', 'titulo' => 'Empalmes', 'texto' => 'Acta de recibimiento, inventario del cargo y firmas digitales.', 'roles' => ['instructor', 'gestor'], 'ruta' => 'talentohumano.empalmes.index', 'seccion' => 'empalmes'],
        ['icono' => 'fa-book-open', 'titulo' => 'Catálogo de cargos', 'texto' => 'Rol, actividades, responsabilidades y requisitos de cada cargo.', 'roles' => ['instructor', 'psicologo', 'gestor', 'aprendiz'], 'ruta' => 'talentohumano.catalogo.index', 'seccion' => 'catalogo'],
        ['icono' => 'fa-user-graduate', 'titulo' => 'Portal del Aprendiz', 'texto' => 'Cronograma, convocatoria, tu postulación, la prueba psicotécnica, tu empalme y tu cargo.', 'roles' => ['aprendiz'], 'ruta' => 'talentohumano.aprendiz.index', 'seccion' => 'aprendiz'],
    ];

    /**
     * Página de presentación de FOLIUM (pública).
     */
    public function index()
    {
        return view('talentohumano::index');
    }

    /**
     * Panel del módulo: punto de partida de FOLIUM después de iniciar sesión.
     */
    public function panel()
    {
        $user = auth()->user();

        // El Administrador y el Líder de la estrategia trabajan desde su submódulo (HU-037)
        if (AccesoTH::veSubmoduloLider($user)) {
            return redirect()->route('talentohumano.lider.tablero');
        }

        $roles = $user->roles->filter(fn ($role) => Str::startsWith($role->slug, 'talentohumano.'))->values();
        $tipos = $roles->map(fn ($role) => Str::after($role->slug, 'talentohumano.'))->all();

        // Si el usuario es únicamente Aprendiz en Talento Humano, llevarlo a su panel dedicado (HU-056)
        if ($tipos === ['aprendiz']) {
            return redirect()->route('talentohumano.aprendiz.index');
        }

        $esInstructor = in_array('instructor', $tipos);

        // Instructor técnico: su propio panel con sus entrevistas, su formato y el comité (SRS v1.5, 2.2 y 2.5)
        // (el menú lateral lo trata igual: solo cuando el rol que lo nombra es Instructor, no si además es Gestor o Psicólogo)
        if (AccesoTH::rolMenuLateral($user) === 'instructor') {
            return view('talentohumano::panel-instructor-tecnico', [
                'user' => $user,
                'secciones' => \Modules\TalentoHumano\Support\PanelInstructor::secciones($user),
            ] + \Modules\TalentoHumano\Support\PanelInstructor::datos($user));
        }

        // Cargar designaciones del usuario (RF-016)
        $designaciones = $user->person_id
            ? \Modules\TalentoHumano\Entities\Designacion::where('person_id', $user->person_id)
                ->whereNull('fecha_retiro')
                ->with('program')
                ->get()
            : collect();

        $designacionesNombres = $designaciones->map(function ($d) {
            return match ($d->tipo) {
                'instructor_th' => 'Instructor de Talento Humano',
                'lider_estrategia' => 'Líder de la estrategia',
                'instructor_tecnico' => 'Instructor técnico' . ($d->program ? " · {$d->program->name}" : ''),
                default => 'Instructor',
            };
        });

        // Fase activa para contexto del dashboard
        $faseActiva = \Modules\TalentoHumano\Entities\Fase::whereIn('estado', ['planeacion', 'seleccion', 'en_curso'])
            ->orderByDesc('numero')
            ->first();

        // Secciones por defecto
        $secciones = self::seccionesDe($user);

        // El Instructor de TH acompaña el cronograma y la convocatoria de la fase en curso, solo en consulta (SRS 2.5)
        if ($faseActiva && AccesoTH::puede($user, 'acompanamiento') && !AccesoTH::puede($user, 'activacion')) {
            $secciones->push(
                ['icono' => 'fa-calendar-days', 'titulo' => 'Cronograma de la fase', 'texto' => 'Consulta las fechas de cada etapa del proceso de selección.', 'url' => route('talentohumano.fases.cronograma.edit', $faseActiva->id)],
                ['icono' => 'fa-bullhorn', 'titulo' => 'Convocatoria de la fase', 'texto' => 'Consulta los cargos ofrecidos y sus requisitos.', 'url' => route('talentohumano.fases.convocatoria.edit', $faseActiva->id)],
            );
        }

        // El Gestor y el Psicólogo tienen su panel con el menú lateral
        return view(AccesoTH::usaMenuLateral($user) ? 'talentohumano::panel-instructor' : 'talentohumano::panel', [
            'user' => $user,
            'roles' => $roles->pluck('name'),
            'designaciones' => $designacionesNombres,
            'esInstructor' => $esInstructor,
            'faseActiva' => $faseActiva,
            'secciones' => $secciones,
            'avisos' => array_merge(
                in_array('gestor', $tipos) ? \Modules\TalentoHumano\Support\AvisosGestor::delPanel() : [],
                // HU-057C: actas de recibimiento que esta persona firma como instructor del área o jefe inmediato
                ($porFirmar = \Modules\TalentoHumano\Support\ActaRecibimiento::porFirmar($user->person_id)->count())
                    ? [["Actas de recibimiento por firmar ({$porFirmar})", 'Firma como instructor del área o jefe inmediato del cargo.', route('talentohumano.actas-firma.index')]]
                    : []
            ),
        ]);
    }

    /**
     * Secciones del módulo que el usuario puede ver (el panel y el menú lateral del Instructor las comparten).
     */
    public static function seccionesDe(User $user): Collection
    {
        $tipos = $user->roles
            ->filter(fn ($role) => Str::startsWith($role->slug, 'talentohumano.'))
            ->map(fn ($role) => Str::after($role->slug, 'talentohumano.'))
            ->values()
            ->all();

        return collect(self::SECCIONES)
            ->filter(fn ($seccion) => isset($seccion['seccion']) ? AccesoTH::puede($user, $seccion['seccion']) : array_intersect($seccion['roles'], $tipos))
            // Postulaciones y Prueba psicotécnica no van en el panel ni en el menú del Gestor: son del instructor y del psicólogo
            ->reject(fn ($seccion) => !empty($seccion['oculta_al_gestor']) && self::soloComoGestor($user, $seccion['seccion']))
            ->values();
    }

    /**
     * Nombres de los roles de Talento Humano y de las designaciones vigentes del usuario, para las etiquetas del menú.
     */
    public static function etiquetasDe(User $user): Collection
    {
        $roles = $user->roles
            ->filter(fn ($role) => Str::startsWith($role->slug, 'talentohumano.'))
            ->pluck('name');

        $designaciones = $user->person_id
            ? \Modules\TalentoHumano\Entities\Designacion::where('person_id', $user->person_id)
                ->whereNull('fecha_retiro')
                ->with('program')
                ->get()
                ->map(fn ($d) => match ($d->tipo) {
                    'instructor_th' => 'Instructor de Talento Humano',
                    'lider_estrategia' => 'Líder de la estrategia',
                    'instructor_tecnico' => 'Instructor técnico' . ($d->program ? " · {$d->program->name}" : ''),
                    default => 'Instructor',
                })
            : collect();

        return $roles->merge($designaciones)->unique()->values();
    }

    /**
     * ¿El usuario llega a la sección únicamente por ser Gestor (sin otro rol o designación que también la habilite)?
     */
    private static function soloComoGestor(User $user, string $seccion): bool
    {
        $funciones = AccesoTH::funciones($user);
        $otras = array_diff(AccesoTH::PERMISOS[$seccion] ?? [], ['gestor']);

        return in_array('gestor', $funciones) && !array_intersect($funciones, $otras) && !AccesoTH::esAdministrador($user);
    }
}
