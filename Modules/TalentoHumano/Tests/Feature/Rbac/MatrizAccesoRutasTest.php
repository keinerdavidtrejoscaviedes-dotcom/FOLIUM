<?php

namespace Modules\TalentoHumano\Tests\Feature\Rbac;

use Illuminate\Support\Facades\DB;
use Modules\TalentoHumano\Tests\TalentoHumanoTestCase;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Matriz RBAC de las 145 rutas del módulo (SRS 2.5 + HU-002 esc. 4 + HU-037 + AccesoTH::PERMISOS).
 *
 * Para cada ruta se hace la petición con cada actor y como invitado:
 *  - Invitado: redirección al inicio de sesión (o 200 en la portada pública).
 *  - Actor autorizado: cualquier respuesta que NO sea 403 ni 5xx (200, 302 por validación, 404 por id inexistente, 422).
 *  - Actor no autorizado: 403 exacto.
 * Cada petición corre en un savepoint que se revierte, para que una acción de un actor no cambie el resultado del siguiente.
 */
class MatrizAccesoRutasTest extends TalentoHumanoTestCase
{
    private const TODOS = ['admin', 'superLider', 'lider', 'instructorTh', 'tecnico', 'instructor', 'psicologo', 'gestor', 'aprendiz', 'sinRol'];
    private const ADMINS = ['admin', 'superLider'];
    private const SUB_LIDER = ['admin', 'superLider', 'lider'];

    // Secciones de AccesoTH: lectura (GET) y escritura (POST/PUT/PATCH/DELETE)
    private const FASES_MOD = ['admin', 'superLider', 'gestor'];
    private const ACTIVACION_VER = ['admin', 'superLider', 'gestor'];
    private const SOLO_GESTOR = ['gestor'];
    private const EVALUADORES_VER = ['admin', 'superLider', 'gestor', 'instructorTh'];
    private const EVALUADORES_MOD = ['gestor', 'instructorTh'];
    private const POSTULACIONES = ['admin', 'superLider', 'gestor', 'instructorTh', 'lider'];
    private const FICHA_ASPIRANTE = ['admin', 'superLider', 'gestor', 'instructorTh', 'lider', 'psicologo', 'instructor', 'tecnico'];
    private const PRUEBAS = ['admin', 'superLider', 'psicologo', 'gestor'];
    private const FORMATO_PSICO = ['psicologo'];
    private const FORMATO_TECNICO = ['superLider', 'lider', 'instructorTh', 'tecnico', 'instructor'];
    private const ENTREVISTAS = ['admin', 'superLider', 'lider', 'instructorTh', 'tecnico', 'instructor', 'psicologo', 'gestor'];
    private const SELECCION = ['admin', 'superLider', 'instructorTh', 'lider'];
    private const REUBICACIONES = ['admin', 'superLider', 'lider', 'instructorTh', 'psicologo', 'tecnico'];
    // El Administrador solo supervisa el proceso (HU-013A, HU-013B): consulta, pero registra solo con su designación
    private const REUBICACIONES_MOD = ['superLider', 'lider'];
    private const POSTULACIONES_MOD = ['superLider', 'gestor', 'instructorTh', 'lider'];
    private const SELECCION_MOD = ['superLider', 'instructorTh', 'lider'];
    private const EMPALMES_MOD = ['gestor', 'instructorTh'];
    private const PRUEBAS_MOD = ['psicologo', 'gestor'];
    // Consulta (solo lectura) de cronograma y convocatoria: el instructor técnico y el rol Instructor entran desde la fusión con Maicol; el Líder
    // también, por tener el rol Instructor. Guardar sigue siendo solo del Gestor (SOLO_GESTOR).
    private const ACOMPANAMIENTO = ['admin', 'superLider', 'gestor', 'instructorTh', 'lider', 'tecnico', 'instructor'];
    private const EMPALMES = ['admin', 'superLider', 'gestor', 'instructorTh'];
    private const APRENDIZ = ['aprendiz'];
    private const CATALOGO = ['admin', 'superLider', 'lider', 'instructorTh', 'tecnico', 'instructor', 'psicologo', 'gestor', 'aprendiz'];
    private const AUTENTICADOS = self::TODOS;
    private const NADIE = [];

    /**
     * Rutas cuyo controlador, además del middleware, exige un contexto propio (ficha habilitada, documento propio, papel en
     * el empalme, evaluador asignado a la entrevista...). Sin ese contexto responden 403 aun para el rol autorizado
     * (HU-049 esc. 3, HU-042B, RN-064, RN-066), así que aquí solo se exige que los demás actores reciban 403; el caso
     * positivo se cubre en las pruebas de reglas de acceso y de flujo.
     */
    private const CON_CONTEXTO_PROPIO = [
        'GET talento-humano/entrevistas/{x}/calificar/{x}',
        'POST talento-humano/entrevistas/{x}/calificar/{x}',
        'POST talento-humano/aprendiz/postulacion',
        'GET talento-humano/aprendiz/documentos/{x}',
        'POST talento-humano/aprendiz/documentos/{x}/reemplazar',
        'POST talento-humano/aprendiz/empalme/inventario',
        'POST talento-humano/aprendiz/empalme/verificacion',
        'POST talento-humano/aprendiz/empalme/visita',
        'POST talento-humano/aprendiz/empalme/firmar',
        'POST talento-humano/aprendiz/satisfaccion/enviar',
    ];

    private array $ids = [];

    public static function rutas(): array
    {
        $r = [
            // Panel y portada
            ['GET', 'talento-humano', 'publica'],
            ['GET', 'Talento-Humano', 'publica'],
            ['GET', 'talento-humano/panel', self::AUTENTICADOS],

            // Submódulo Instructor Líder (HU-037)
            ['GET', 'talento-humano/lider', self::SUB_LIDER],
            ['GET', 'talento-humano/lider/catalogo', self::SUB_LIDER],
            ['GET', 'talento-humano/lider/catalogo/nuevo', self::ADMINS],
            ['POST', 'talento-humano/lider/catalogo', self::ADMINS],
            ['GET', 'talento-humano/lider/catalogo/{cargo}/editar', self::ADMINS],
            ['PUT', 'talento-humano/lider/catalogo/{cargo}', self::ADMINS],
            ['PATCH', 'talento-humano/lider/catalogo/{cargo}/inactivar', self::ADMINS],
            ['PATCH', 'talento-humano/lider/catalogo/{cargo}/reactivar', self::ADMINS],
            ['DELETE', 'talento-humano/lider/catalogo/{cargo}', self::ADMINS],
            ['PUT', 'talento-humano/lider/catalogo/{cargo}/inventario', self::ADMINS],
            ['GET', 'talento-humano/lider/catalogo/{cargo}', self::SUB_LIDER],
            ['GET', 'talento-humano/lider/parametros', self::SUB_LIDER],
            ['GET', 'talento-humano/niveles-areas', ['admin', 'superLider', 'lider', 'instructorTh']],
            ['PATCH', 'talento-humano/lider/parametros/niveles/{clave}', self::ADMINS],
            ['PATCH', 'talento-humano/lider/parametros/areas/{area}', self::ADMINS],
            ['POST', 'talento-humano/lider/parametros/areas', self::ADMINS],
            ['GET', 'talento-humano/lider/programas', self::ADMINS],
            ['POST', 'talento-humano/lider/programas', self::ADMINS],
            ['PATCH', 'talento-humano/lider/programas/{programa}/estado', self::ADMINS],
            ['GET', 'talento-humano/lider/designaciones', self::SUB_LIDER],
            ['POST', 'talento-humano/lider/designaciones', self::ADMINS],
            ['POST', 'talento-humano/lider/designaciones/{designacion}/reasignar', self::ADMINS],
            ['PATCH', 'talento-humano/lider/designaciones/{designacion}/retirar', self::ADMINS],
            ['PATCH', 'talento-humano/lider/designaciones/{designacion}', self::ADMINS],
            ['GET', 'talento-humano/lider/plantillas', self::SUB_LIDER],
            ['GET', 'talento-humano/lider/plantillas/nueva', self::ADMINS],
            ['POST', 'talento-humano/lider/plantillas', self::ADMINS],
            ['GET', 'talento-humano/lider/plantillas/{plantilla}/editar', self::ADMINS],
            ['PUT', 'talento-humano/lider/plantillas/{plantilla}', self::ADMINS],
            ['PATCH', 'talento-humano/lider/plantillas/{plantilla}/activar', self::ADMINS],
            ['GET', 'talento-humano/lider/plantillas/{plantilla}', self::SUB_LIDER],
            ['GET', 'talento-humano/lider/asignaciones', self::SUB_LIDER],
            ['PATCH', 'talento-humano/lider/asignaciones/{asignacion}/suspender', self::SUB_LIDER],
            ['PATCH', 'talento-humano/lider/asignaciones/{asignacion}/reactivar', self::SUB_LIDER],
            ['POST', 'talento-humano/lider/asignaciones/fase', self::ADMINS],
            ['GET', 'talento-humano/lider/asignaciones/inicial', self::ADMINS],
            ['POST', 'talento-humano/lider/asignaciones/inicial', self::ADMINS],
            ['GET', 'talento-humano/lider/asignaciones/carga-masiva', self::ADMINS],
            ['GET', 'talento-humano/lider/asignaciones/carga-masiva/plantilla', self::ADMINS],
            ['POST', 'talento-humano/lider/asignaciones/carga-masiva/validar', self::ADMINS],
            ['POST', 'talento-humano/lider/asignaciones/carga-masiva/confirmar', self::ADMINS],
            ['POST', 'talento-humano/lider/asignaciones/carga-masiva/cancelar', self::ADMINS],
            ['GET', 'talento-humano/lider/asignaciones/carga-masiva/{carga}/rechazadas', self::ADMINS],
            ['GET', 'talento-humano/lider/asignaciones/{asignacion}', self::SUB_LIDER],
            ['GET', 'talento-humano/lider/alertas', self::ADMINS],
            ['PATCH', 'talento-humano/lider/alertas/leidas', self::ADMINS],
            ['PATCH', 'talento-humano/lider/alertas/{alerta}/leida', self::ADMINS],
            ['POST', 'talento-humano/lider/alertas/sicefa/probar', self::ADMINS],
            ['POST', 'talento-humano/lider/alertas/correos/{notificacion}/reintentar', self::ADMINS],
            ['GET', 'talento-humano/lider/aprobaciones', self::SUB_LIDER],
            ['GET', 'talento-humano/lider/aprobaciones/cronogramas/{cronograma}', self::SUB_LIDER],
            // HU-035A/B, SRS 2.5: solo quien tiene la designación de Líder aprueba o rechaza (el Administrador consulta)
            ['PATCH', 'talento-humano/lider/aprobaciones/cronogramas/{cronograma}/aprobar', ['superLider', 'lider']],
            ['PATCH', 'talento-humano/lider/aprobaciones/cronogramas/{cronograma}/rechazar', ['superLider', 'lider']],
            ['GET', 'talento-humano/lider/supervision', self::SUB_LIDER],
            ['GET', 'talento-humano/lider/supervision/empalmes', self::SUB_LIDER],
            ['GET', 'talento-humano/lider/supervision/actas', self::SUB_LIDER],
            ['GET', 'talento-humano/lider/auditoria', self::SUB_LIDER],
            ['GET', 'talento-humano/lider/auditoria/exportar', self::SUB_LIDER],
            // La auditoría no se modifica: 403 para TODOS (HU-002 esc. 3)
            ['POST', 'talento-humano/lider/auditoria', self::NADIE],
            ['PUT', 'talento-humano/lider/auditoria/1', self::NADIE],
            ['PATCH', 'talento-humano/lider/auditoria/1', self::NADIE],
            ['DELETE', 'talento-humano/lider/auditoria/1', self::NADIE],

            // Postulaciones y ficha del aspirante (HU-024, HU-042B)
            ['GET', 'talento-humano/postulaciones', self::POSTULACIONES],
            ['POST', 'talento-humano/postulaciones/{x}/analisis', self::POSTULACIONES_MOD],
            ['GET', 'talento-humano/postulaciones/{x}', self::FICHA_ASPIRANTE],
            ['GET', 'talento-humano/postulaciones/{x}/documentos/{x}', self::FICHA_ASPIRANTE],

            // Entrevistas (HU-040 a HU-043)
            ['GET', 'talento-humano/entrevistas', self::ENTREVISTAS],
            ['GET', 'talento-humano/entrevistas/formato', self::FORMATO_TECNICO],
            ['POST', 'talento-humano/entrevistas/formato', self::FORMATO_TECNICO],
            ['GET', 'talento-humano/entrevistas/{x}/calificar/{x}', self::ENTREVISTAS],
            ['POST', 'talento-humano/entrevistas/{x}/calificar/{x}', self::ENTREVISTAS],

            // Selección y reubicaciones (HU-035, HU-036, HU-038)
            ['GET', 'talento-humano/seleccion', self::SELECCION],
            ['GET', 'talento-humano/seleccion/validar/{x}', self::SELECCION],
            ['POST', 'talento-humano/seleccion/validar/{x}', self::SELECCION_MOD],
            ['GET', 'talento-humano/seleccion/reubicaciones', self::REUBICACIONES],
            ['POST', 'talento-humano/seleccion/reubicaciones', self::REUBICACIONES_MOD],

            // Empalmes (RF-013)
            ['GET', 'talento-humano/empalmes', self::EMPALMES],
            ['GET', 'talento-humano/empalmes/{x}', self::EMPALMES],
            ['POST', 'talento-humano/empalmes/{x}/item/{x}/toggle', self::EMPALMES_MOD],
            ['POST', 'talento-humano/empalmes/{x}/items', self::EMPALMES_MOD],
            ['POST', 'talento-humano/empalmes/{x}/firmar', self::EMPALMES_MOD],
            // HU-030 esc. 7: el visto bueno es solo del Gestor (el controlador lo exige además de la sección)
            ['POST', 'talento-humano/empalmes/{x}/visto-bueno', ['gestor']],

            // Catálogo de consulta (RF-019)
            ['GET', 'talento-humano/catalogo', self::CATALOGO],
            ['GET', 'talento-humano/catalogo/{cargo}', self::CATALOGO],

            // Pruebas psicotécnicas (HU-039)
            ['GET', 'talento-humano/pruebas-psicotecnicas', self::PRUEBAS],
            ['GET', 'talento-humano/pruebas-psicotecnicas/crear', self::PRUEBAS_MOD],
            ['POST', 'talento-humano/pruebas-psicotecnicas', self::PRUEBAS_MOD],
            ['GET', 'talento-humano/pruebas-psicotecnicas/preguntas/{x}/imagen', self::PRUEBAS],
            ['GET', 'talento-humano/pruebas-psicotecnicas/{x}', self::PRUEBAS],
            ['GET', 'talento-humano/pruebas-psicotecnicas/{x}/editar', self::PRUEBAS_MOD],
            ['PUT', 'talento-humano/pruebas-psicotecnicas/{x}', self::PRUEBAS_MOD],
            ['PATCH', 'talento-humano/pruebas-psicotecnicas/{x}/estado', self::PRUEBAS_MOD],

            // Formato de la entrevista psicológica (HU-040)
            ['GET', 'talento-humano/formato-entrevista', self::FORMATO_PSICO],
            ['PUT', 'talento-humano/formato-entrevista', self::FORMATO_PSICO],

            // Fases (HU-011) y preparación (HU-017 a HU-022)
            ['POST', 'talento-humano/fases', self::FASES_MOD],
            ['PUT', 'talento-humano/fases/{fase}', self::FASES_MOD],
            ['DELETE', 'talento-humano/fases/{fase}', self::FASES_MOD],
            ['GET', 'talento-humano/fases', self::ACTIVACION_VER],
            ['GET', 'talento-humano/fases/{fase}', self::ACTIVACION_VER],
            ['GET', 'talento-humano/fases/{fase}/cronograma', self::ACOMPANAMIENTO],
            ['PUT', 'talento-humano/fases/{fase}/cronograma', self::SOLO_GESTOR],
            ['GET', 'talento-humano/fases/{fase}/convocatoria', self::ACOMPANAMIENTO],
            ['PUT', 'talento-humano/fases/{fase}/convocatoria', self::SOLO_GESTOR],
            ['GET', 'talento-humano/fases/{fase}/fichas', self::ACTIVACION_VER],
            ['PUT', 'talento-humano/fases/{fase}/fichas', self::SOLO_GESTOR],
            ['GET', 'talento-humano/fases/{fase}/fichas/{x}/aprendices', self::ACTIVACION_VER],
            ['POST', 'talento-humano/fases/{fase}/fichas/{x}/datos', self::SOLO_GESTOR],
            ['GET', 'talento-humano/fases/{fase}/cargos', self::ACTIVACION_VER],
            ['PUT', 'talento-humano/fases/{fase}/cargos', self::SOLO_GESTOR],

            // Programación del proceso (HU-025, HU-027, HU-028, HU-029 a HU-033)
            ['GET', 'talento-humano/fases/{fase}/prueba', self::ACTIVACION_VER],
            ['POST', 'talento-humano/fases/{fase}/prueba', self::SOLO_GESTOR],
            ['GET', 'talento-humano/fases/{fase}/entrevistas', self::ACTIVACION_VER],
            // El formulario de citación exige permiso de modificar (el Administrador solo supervisa)
            ['GET', 'talento-humano/fases/{fase}/entrevistas/programar', self::SOLO_GESTOR],
            ['POST', 'talento-humano/fases/{fase}/entrevistas', self::SOLO_GESTOR],
            ['DELETE', 'talento-humano/fases/{fase}/entrevistas/{x}', self::SOLO_GESTOR],
            ['GET', 'talento-humano/fases/{fase}/seleccion', self::ACTIVACION_VER],
            ['POST', 'talento-humano/fases/{fase}/seleccion/calcular', self::SOLO_GESTOR],
            ['GET', 'talento-humano/fases/{fase}/acta', self::ACTIVACION_VER],
            ['POST', 'talento-humano/fases/{fase}/acta/publicar', self::SOLO_GESTOR],
            ['GET', 'talento-humano/fases/{fase}/empalmes', self::ACTIVACION_VER],
            ['POST', 'talento-humano/fases/{fase}/empalmes/preparar', self::SOLO_GESTOR],
            ['POST', 'talento-humano/fases/{fase}/empalmes/citar', self::SOLO_GESTOR],
            ['POST', 'talento-humano/fases/{fase}/empalmes/{x}/inventario/validar', self::SOLO_GESTOR],
            ['POST', 'talento-humano/fases/{fase}/empalmes/{x}/inventario/devolver', self::SOLO_GESTOR],
            ['POST', 'talento-humano/fases/{fase}/empalmes/{x}/firmantes', self::SOLO_GESTOR],
            ['POST', 'talento-humano/fases/{fase}/empalmes/cerrar-fase-saliente', self::SOLO_GESTOR],

            // Evaluadores (HU-026A, HU-026B)
            ['GET', 'talento-humano/evaluadores', self::EVALUADORES_VER],
            ['GET', 'talento-humano/fases/{fase}/evaluadores', self::EVALUADORES_VER],
            ['POST', 'talento-humano/fases/{fase}/evaluadores', self::EVALUADORES_MOD],
            ['DELETE', 'talento-humano/fases/{fase}/evaluadores/{x}', self::EVALUADORES_MOD],
            ['PATCH', 'talento-humano/fases/{fase}/evaluadores/{x}/restaurar', self::EVALUADORES_MOD],

            // Actas por firmar (HU-057C): cualquier usuario autenticado ve SU lista; la firma la valida el controlador
            ['GET', 'talento-humano/actas-por-firmar', self::AUTENTICADOS],

            // Portal del Aprendiz (HU-043 a HU-057, RN-066)
            ['GET', 'talento-humano/aprendiz', self::APRENDIZ],
            ['GET', 'talento-humano/aprendiz/cronograma', self::APRENDIZ],
            ['GET', 'talento-humano/aprendiz/convocatoria', self::APRENDIZ],
            ['GET', 'talento-humano/aprendiz/postularme', self::APRENDIZ],
            ['POST', 'talento-humano/aprendiz/postulacion', self::APRENDIZ],
            ['GET', 'talento-humano/aprendiz/mi-postulacion', self::APRENDIZ],
            ['GET', 'talento-humano/aprendiz/documentos/{x}', self::APRENDIZ],
            ['POST', 'talento-humano/aprendiz/documentos/{x}/reemplazar', self::APRENDIZ],
            ['GET', 'talento-humano/aprendiz/prueba', self::APRENDIZ],
            ['GET', 'talento-humano/aprendiz/prueba/preguntas/{x}/imagen', self::APRENDIZ],
            ['POST', 'talento-humano/aprendiz/prueba/progreso', self::APRENDIZ],
            ['POST', 'talento-humano/aprendiz/prueba/enviar', self::APRENDIZ],
            ['GET', 'talento-humano/aprendiz/acta', self::APRENDIZ],
            ['GET', 'talento-humano/aprendiz/empalme', self::APRENDIZ],
            ['POST', 'talento-humano/aprendiz/empalme/inventario', self::APRENDIZ],
            ['POST', 'talento-humano/aprendiz/empalme/verificacion', self::APRENDIZ],
            ['POST', 'talento-humano/aprendiz/empalme/visita', self::APRENDIZ],
            ['POST', 'talento-humano/aprendiz/empalme/firmar', self::APRENDIZ],
            ['GET', 'talento-humano/aprendiz/satisfaccion', self::APRENDIZ],
            ['POST', 'talento-humano/aprendiz/satisfaccion/enviar', self::APRENDIZ],
            ['GET', 'talento-humano/aprendiz/cargo', self::APRENDIZ],
        ];

        $casos = [];
        foreach ($r as [$metodo, $uri, $permitidos]) {
            $casos["{$metodo} {$uri}"] = [$metodo, $uri, $permitidos];
        }

        return $casos;
    }

    protected function setUp(): void
    {
        parent::setUp();

        // Todos los actores y datos se crean ANTES de los savepoints de cada petición
        foreach (self::TODOS as $actor) {
            $this->actor($actor);
        }

        $fase = $this->crearFase();
        $cargo = $this->cargoActivo();
        $this->ids = [
            'fase' => $fase->id,
            'cargo' => $cargo->id,
            'plantilla' => $this->plantillaId(),
            'designacion' => DB::table('th_designaciones')->whereNull('fecha_retiro')->value('id'),
            'cronograma' => $this->crearCronograma($fase),
            'asignacion' => DB::table('th_asignaciones')->insertGetId([
                'person_id' => $this->actor('aprendiz')->person_id, 'cargo_id' => $cargo->id, 'fase_id' => $fase->id,
                'estado' => 'vigente', 'origen' => 'acta', 'fecha_inicio' => today(), 'created_at' => now(), 'updated_at' => now(),
            ]),
            'carga' => DB::table('th_cargas_iniciales')->insertGetId([
                'fase_id' => $fase->id, 'archivo' => 'qa.xlsx', 'justificacion' => 'Prueba automatizada',
                'cargada_por' => $this->actor('superLider')->person_id, 'created_at' => now(), 'updated_at' => now(),
            ]),
            'alerta' => DB::table('th_alertas')->insertGetId([
                'tipo' => 'qa', 'titulo' => 'Alerta de prueba', 'created_at' => now(), 'updated_at' => now(),
            ]),
            'notificacion' => DB::table('th_notificaciones_fallidas')->insertGetId([
                'destinatarios' => json_encode(['qa@folium.test']), 'asunto' => 'QA', 'cuerpo' => 'QA', 'error' => 'QA', 'intentos' => 3,
                'created_at' => now(), 'updated_at' => now(),
            ]),
            'clave' => 'Equipo',
            'area' => DB::table('th_areas')->orderBy('id')->value('id'),
            'programa' => DB::table('programs')->where('program_type', 'Tecnólogo')->whereNull('deleted_at')->orderBy('id')->value('id'),
            'x' => 999999,
        ];
    }

    #[DataProvider('rutas')]
    public function test_ruta_respeta_matriz_de_permisos(string $metodo, string $plantilla, array|string $permitidos): void
    {
        $uri = '/' . preg_replace_callback('/\{(\w+)\}/', fn ($m) => $this->ids[$m[1]], $plantilla);
        $fallas = [];

        // Invitado
        $respuesta = $this->peticion($metodo, $uri, null);
        if ($permitidos === 'publica') {
            if (!in_array($respuesta->getStatusCode(), [200, 302])) {
                $fallas[] = "invitado: esperaba 200/302 en ruta pública y obtuvo {$respuesta->getStatusCode()}";
            }

            $this->assertSame([], $fallas, implode("\n", $fallas));

            return;
        }
        if (!$respuesta->isRedirect() || !str_contains((string) $respuesta->headers->get('Location'), '/login')) {
            $fallas[] = "invitado: esperaba redirección a /login y obtuvo {$respuesta->getStatusCode()}";
        }

        foreach (self::TODOS as $actor) {
            $respuesta = $this->peticion($metodo, $uri, $actor);
            $codigo = $respuesta->getStatusCode();
            $permitido = in_array($actor, $permitidos, true);

            if ($permitido && $codigo === 403 && !in_array("{$metodo} {$plantilla}", self::CON_CONTEXTO_PROPIO, true)) {
                $fallas[] = "{$actor}: debía tener acceso y recibió 403";
            } elseif ($permitido && $codigo >= 500) {
                $fallas[] = "{$actor}: error {$codigo} → " . $this->resumenExcepcion($respuesta);
            } elseif (!$permitido && $codigo !== 403) {
                $fallas[] = "{$actor}: debía recibir 403 y recibió {$codigo}";
            }
        }

        $this->assertSame([], $fallas, "{$metodo} {$plantilla}\n" . implode("\n", $fallas));
    }

    private function peticion(string $metodo, string $uri, ?string $actor)
    {
        DB::beginTransaction();
        try {
            $this->app['auth']->forgetGuards();
            if ($actor) {
                $this->actingAs($this->actor($actor));
            }

            return $this->call($metodo, $uri, [], [], [], ['HTTP_REFERER' => url('/talento-humano/panel')]);
        } finally {
            DB::rollBack();
            $this->flushSession();
        }
    }

    private function resumenExcepcion($respuesta): string
    {
        $e = $respuesta->exception;

        return $e ? class_basename($e) . ': ' . mb_substr($e->getMessage(), 0, 220) . ' @ ' . basename($e->getFile()) . ':' . $e->getLine() : 'sin excepción';
    }
}
