<?php

namespace Modules\TalentoHumano\Tests\Feature\Rbac;

use Illuminate\Support\Facades\DB;
use Modules\TalentoHumano\Tests\TalentoHumanoTestCase;

/**
 * Comportamiento que exige la documentación (Historias de Usuario v4 y SRS v1.6, sección 2.5) y que se contrasta con la
 * implementación. Una prueba que falla aquí es una BRECHA documentación-vs-código, no un error del setup.
 */
class BrechasDocumentacionTest extends TalentoHumanoTestCase
{
    /**
     * HU-037D esc. 1: el Gestor consulta los aprendices por reubicar y los cargos vacantes, SIN puntajes.
     * Implementado en la página del acta de seleccionados del Gestor (no en «Reubicaciones», que es del Líder).
     */
    public function test_hu037d_gestor_ve_aprendices_por_reubicar_sin_puntajes(): void
    {
        $fase = $this->crearFase();
        $convocatoria = $this->crearConvocatoria($fase, 'cerrada');
        $this->crearPostulacion($convocatoria, $this->cuenta('tp.03')->person_id, ['estado' => 'no_seleccionado', 'puntaje_total' => 77.45]);

        $this->comoActor('gestor')->get("/talento-humano/fases/{$fase->id}/acta")->assertOk()
            ->assertSee('Aprendices por reubicar')
            ->assertDontSee('77.45')->assertDontSee('77,45');
        // HU-037D esc. 2: la pantalla de puntajes del comité sigue cerrada para el Gestor
        $this->get('/talento-humano/seleccion/reubicaciones')->assertForbidden();
    }

    /**
     * HU-037C esc. 1 y SRS 2.5 ("Registrar Reubicaciones": Instructor de TH, técnico y psicólogo participan en el comité):
     * el integrante del comité consulta el caso del aprendiz no seleccionado, solo para consulta.
     */
    public function test_hu037c_integrante_del_comite_consulta_el_caso(): void
    {
        foreach (['instructorTh', 'psicologo', 'tecnico'] as $integrante) {
            $codigo = $this->comoActor($integrante)->get('/talento-humano/seleccion/reubicaciones')->getStatusCode();
            $this->assertNotSame(403, $codigo, "{$integrante} (integrante del comité) no puede consultar los casos de reubicación");
            // Solo consulta: la decisión la registra el Líder
            $this->post('/talento-humano/seleccion/reubicaciones', [])->assertForbidden();
        }
    }

    /**
     * HU-035A (actor: Instructor Líder) y SRS 2.5 ("Elaborar y Modificar Cronograma": Admin = No, Líder = Aprueba):
     * un Administrador SIN la designación de Líder no debería aprobar el cronograma.
     */
    public function test_hu035a_solo_el_instructor_lider_aprueba_el_cronograma(): void
    {
        $fase = $this->crearFase();
        $cronograma = $this->crearCronograma($fase, 'enviado');

        $this->comoActor('admin')->get("/talento-humano/lider/aprobaciones/cronogramas/{$cronograma}")->assertOk()
            ->assertSee('La aprobación del cronograma le corresponde al Líder de la estrategia')
            ->assertDontSee(route('talentohumano.lider.aprobaciones.aprobar', $cronograma), false);
        $this->patch("/talento-humano/lider/aprobaciones/cronogramas/{$cronograma}/aprobar")->assertForbidden();
        $this->patch("/talento-humano/lider/aprobaciones/cronogramas/{$cronograma}/rechazar", ['motivo' => 'x'])->assertForbidden();

        $this->assertSame('enviado', DB::table('th_cronogramas')->where('id', $cronograma)->value('estado'),
            'Un Administrador sin designación de Líder aprobó el cronograma');
        $this->assertSame(2, $this->auditoriaDenegadaPara($this->actor('admin')));

        // El Líder sí ve los botones y aprueba
        $this->comoActor('lider')->get("/talento-humano/lider/aprobaciones/cronogramas/{$cronograma}")
            ->assertSee(route('talentohumano.lider.aprobaciones.aprobar', $cronograma), false);
        $this->patch("/talento-humano/lider/aprobaciones/cronogramas/{$cronograma}/aprobar")->assertSessionHas('success');
        $this->assertSame('aprobado', DB::table('th_cronogramas')->where('id', $cronograma)->value('estado'));
    }

    /**
     * HU-038C: el Líder consulta la convocatoria desde su submódulo (Supervisión). SRS 2.5 "Gestionar Convocatorias":
     * Instructor de TH = Acompaña.
     */
    public function test_hu038c_lider_ve_la_convocatoria_en_supervision(): void
    {
        $fase = $this->crearFase();
        $this->crearConvocatoria($fase);

        $this->comoActor('lider')->get('/talento-humano/lider/supervision')->assertOk()->assertSee('Convocatoria QA');
    }

    public function test_srs25_instructor_th_acompana_la_convocatoria(): void
    {
        $fase = $this->crearFase();
        $this->crearConvocatoria($fase);

        $respuesta = $this->comoActor('instructorTh')->get("/talento-humano/fases/{$fase->id}/convocatoria");
        $this->assertNotSame(403, $respuesta->getStatusCode(), 'El Instructor de TH no puede consultar la convocatoria que acompaña (SRS 2.5)');
        // Solo consulta: sin botones para guardar o publicar, y el cambio se rechaza
        $respuesta->assertDontSee('value="publicar"', false)->assertDontSee('value="guardar"', false);
        $this->put("/talento-humano/fases/{$fase->id}/convocatoria", ['titulo' => 'Cambio QA'])->assertForbidden();
    }

    /**
     * SRS 2.5 "Elaborar y Modificar Cronograma": Instructor de TH = Acompaña.
     */
    public function test_srs25_instructor_th_acompana_el_cronograma(): void
    {
        $fase = $this->crearFase();

        $codigo = $this->comoActor('instructorTh')->get("/talento-humano/fases/{$fase->id}/cronograma")->getStatusCode();
        $this->assertNotSame(403, $codigo, 'El Instructor de TH no puede ver el cronograma que acompaña');
        $this->put("/talento-humano/fases/{$fase->id}/cronograma", [])->assertForbidden();
    }

    /**
     * SRS 2.6 / RN-063: el Gestor no ve calificaciones de entrevista. Abrir el formulario de calificación de una
     * entrevista debe negarse por permiso, no solo por no encontrar el registro.
     */
    public function test_rn063_gestor_no_entra_a_calificar_entrevistas(): void
    {
        $codigo = $this->comoActor('gestor')->get('/talento-humano/entrevistas/999999/calificar/999999')->getStatusCode();
        $this->assertSame(403, $codigo, 'El Gestor pasa el permiso de "entrevistas" y llega a la calificación (solo lo frena un 404)');
    }
}
