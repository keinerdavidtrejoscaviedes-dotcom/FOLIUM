<?php

namespace Modules\TalentoHumano\Tests\Feature\Verificacion;

use Symfony\Component\HttpKernel\Exception\HttpException;
use Modules\TalentoHumano\Support\AccesoTH;
use Modules\TalentoHumano\Tests\TalentoHumanoTestCase;

/**
 * Ajustes de la auditoría de roles: el Administrador solo supervisa (HU-013A, HU-013B), trazabilidad sin persona por
 * defecto (HU-002B), el Gestor solo opera su fase (HU-032 esc. 4) y el Instructor de TH consulta niveles y áreas
 * (HU-058D, HU-062C).
 */
class VerificacionAuditoriaRolesTest extends TalentoHumanoTestCase
{
    public function test_hu013_el_administrador_solo_supervisa_el_proceso(): void
    {
        $admin = $this->actor('admin');
        foreach (['postulaciones', 'seleccion', 'reubicaciones', 'empalmes', 'pruebas', 'evaluadores'] as $seccion) {
            $this->assertTrue(AccesoTH::puede($admin, $seccion), "El Administrador consulta {$seccion}");
            $this->assertFalse(AccesoTH::puedeModificar($admin, $seccion), "El Administrador no registra en {$seccion}");
        }
        // Lo que sí administra
        $this->assertTrue(AccesoTH::puedeModificar($admin, 'catalogo'));

        // Con una designación que habilita la sección, actúa con ella
        $adminLider = $this->crearUsuario(['talentohumano.admin'], ['lider_estrategia']);
        $this->assertTrue(AccesoTH::puedeModificar($adminLider, 'seleccion'));
    }

    public function test_hu002b_sin_persona_no_se_registra_a_nombre_de_otro(): void
    {
        $sinPersona = $this->actor('admin')->replicate();
        $sinPersona->person_id = null;
        $this->actingAs($sinPersona);

        try {
            AccesoTH::personaQueRegistra();
            $this->fail('Debía negar el registro sin persona');
        } catch (HttpException $e) {
            $this->assertSame(403, $e->getStatusCode());
        }

        $this->assertNull(AccesoTH::designacionValidadora($this->actor('admin')));
        $this->assertSame('lider_estrategia', AccesoTH::designacionValidadora($this->actor('lider')));
        $this->assertSame('instructor_th', AccesoTH::designacionValidadora($this->actor('instructorTh')));
    }

    public function test_hu032_el_gestor_solo_opera_su_fase(): void
    {
        $actual = $this->crearFase(['estado' => 'en_curso']);
        $otra = $this->crearFase(['numero' => $actual->numero + 5, 'estado' => 'cerrada']);
        $siguiente = $this->crearFase(['numero' => $actual->numero + 6]);
        $this->assertSame($actual->id, \Modules\TalentoHumano\Entities\Fase::actual()->id);

        $this->comoActor('gestor')->get("/talento-humano/fases/{$otra->id}")->assertForbidden();
        $this->assertFalse(AccesoTH::puedeOperarFase($this->actor('gestor'), $otra->id));
        $this->assertTrue(AccesoTH::puedeOperarFase($this->actor('gestor'), $actual->id));
        // Prepara la fase siguiente desde la suya
        $this->assertTrue(AccesoTH::puedeOperarFase($this->actor('gestor'), $siguiente->id));
        $this->assertTrue(AccesoTH::puedeOperarFase($this->actor('admin'), $otra->id));
    }

    public function test_hu058d_hu062c_el_instructor_de_th_consulta_niveles_y_areas(): void
    {
        $this->comoActor('instructorTh')->get('/talento-humano/niveles-areas')->assertOk()
            ->assertSee('Niveles jerárquicos')->assertSee('Solo el Administrador puede activar o desactivar')
            ->assertDontSee('Agregar área')->assertDontSee('/talento-humano/lider/parametros/niveles', false);
        $this->comoActor('instructorTh')->get('/talento-humano/niveles-areas?vista=areas')->assertOk()->assertSee('Áreas funcionales');
        $this->comoActor('instructorTh')->get('/talento-humano/panel')->assertOk()->assertSee('Niveles y áreas');

        // No cambia nada
        $this->comoActor('instructorTh')->patch('/talento-humano/lider/parametros/niveles/Equipo')->assertForbidden();

        foreach (['aprendiz', 'tecnico', 'sinRol'] as $actor) {
            $this->comoActor($actor)->get('/talento-humano/niveles-areas')->assertForbidden();
        }
    }
}
