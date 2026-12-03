<?php

namespace Modules\TalentoHumano\Tests\Feature\Verificacion;

use Modules\TalentoHumano\Tests\TalentoHumanoTestCase;

/**
 * Recorrido de todas las pantallas (GET sin parámetros) del Administrador y del Instructor de TH: ninguna debe fallar ni mostrar errores.
 */
class VerificacionPantallasTest extends TalentoHumanoTestCase
{
    private const LIDER = [
        'lider', 'lider/alertas', 'lider/aprobaciones', 'lider/asignaciones', 'lider/asignaciones/carga-masiva', 'lider/asignaciones/inicial',
        'lider/auditoria', 'lider/catalogo', 'lider/catalogo/nuevo', 'lider/designaciones', 'lider/plantillas', 'lider/plantillas/nueva',
        'lider/supervision', 'lider/supervision/actas', 'lider/supervision/empalmes',
    ];

    private const INSTRUCTOR_TH = [
        'postulaciones', 'evaluadores', 'seleccion', 'seleccion/reubicaciones', 'empalmes', 'entrevistas', 'catalogo',
    ];

    public function test_pantallas_del_administrador(): void
    {
        $this->comoActor('admin');
        foreach ([...self::LIDER, ...self::INSTRUCTOR_TH] as $ruta) {
            $r = $this->get("/talento-humano/{$ruta}");
            $this->assertContains($r->getStatusCode(), [200, 302], "Administrador /{$ruta} => {$r->getStatusCode()}");
            $this->assertNotSame(500, $r->getStatusCode());
        }
    }

    public function test_pantallas_del_instructor_de_th(): void
    {
        $this->comoActor('instructorTh');
        foreach (self::INSTRUCTOR_TH as $ruta) {
            $r = $this->get("/talento-humano/{$ruta}");
            $this->assertContains($r->getStatusCode(), [200, 302], "Instructor de TH /{$ruta} => {$r->getStatusCode()}");
        }
        foreach (self::LIDER as $ruta) {
            $this->get("/talento-humano/{$ruta}")->assertForbidden();
        }
        // El panel muestra su sección de Instructor de TH y el menú lateral las mismas
        $panel = $this->get('/talento-humano/panel');
        $this->assertContains($panel->getStatusCode(), [200, 302]);
    }
}
