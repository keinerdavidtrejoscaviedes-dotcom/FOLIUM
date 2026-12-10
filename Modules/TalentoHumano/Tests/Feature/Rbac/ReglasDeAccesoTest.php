<?php

namespace Modules\TalentoHumano\Tests\Feature\Rbac;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Modules\TalentoHumano\Tests\TalentoHumanoTestCase;

/**
 * Reglas de acceso que no se ven en la matriz de rutas: redirección del panel por rol (HU-002A), registro de los intentos
 * denegados (HU-002B), Administrador en modo supervisión (HU-013A), Líder que suple al Gestor (HU-017C, HU-019D),
 * pertenencia de documentos del Aprendiz (HU-049 esc. 3) y visto bueno solo del Gestor (HU-030 esc. 7).
 */
class ReglasDeAccesoTest extends TalentoHumanoTestCase
{
    public function test_panel_lleva_a_cada_rol_a_su_espacio(): void
    {
        $this->comoActor('admin')->get('/talento-humano/panel')->assertRedirect(route('talentohumano.lider.tablero'));
        $this->comoActor('lider')->get('/talento-humano/panel')->assertRedirect(route('talentohumano.lider.tablero'));
        $this->comoActor('aprendiz')->get('/talento-humano/panel')->assertRedirect(route('talentohumano.aprendiz.index'));
        $this->comoActor('gestor')->get('/talento-humano/panel')->assertOk();
        $this->comoActor('psicologo')->get('/talento-humano/panel')->assertOk();
        $this->comoActor('instructor')->get('/talento-humano/panel')->assertOk();
    }

    public function test_panel_del_gestor_solo_ofrece_sus_secciones(): void
    {
        $respuesta = $this->comoActor('gestor')->get('/talento-humano/panel')->assertOk();
        $respuesta->assertSee(route('talentohumano.fases.index'), false);
        $respuesta->assertDontSee(route('talentohumano.seleccion.reubicaciones'), false);
        $respuesta->assertDontSee(route('talentohumano.formato.edit'), false);
    }

    public function test_mis_entrevistas_ofrece_el_formato_solo_a_quien_califica(): void
    {
        $this->comoActor('gestor')->get('/talento-humano/entrevistas')->assertOk()->assertDontSee('Mi formato de entrevista');
        $this->comoActor('psicologo')->get('/talento-humano/entrevistas')->assertOk()->assertSee(route('talentohumano.formato.edit'), false);
    }

    public function test_intento_denegado_queda_en_la_auditoria(): void
    {
        $aprendiz = $this->actor('aprendiz');
        $antes = $this->auditoriaDenegadaPara($aprendiz);

        $this->actingAs($aprendiz)->get('/talento-humano/lider/catalogo')->assertForbidden();
        $this->post('/talento-humano/fases', ['numero' => 1])->assertForbidden();

        $this->assertSame($antes + 2, $this->auditoriaDenegadaPara($aprendiz), 'HU-002B: cada intento denegado debe quedar registrado');
    }

    public function test_auditoria_no_se_puede_modificar_ni_por_el_administrador(): void
    {
        $admin = $this->actor('superLider');
        $id = DB::table('audits')->value('id') ?? 1;
        $antes = DB::table('audits')->where('id', $id)->first();

        $this->actingAs($admin)->delete("/talento-humano/lider/auditoria/{$id}")->assertForbidden();
        $this->put("/talento-humano/lider/auditoria/{$id}", ['event' => 'x'])->assertForbidden();

        $this->assertEquals($antes, DB::table('audits')->where('id', $id)->first());
        $this->assertGreaterThanOrEqual(2, $this->auditoriaDenegadaPara($admin));
    }

    public function test_administrador_supervisa_la_preparacion_sin_modificarla(): void
    {
        $fase = $this->crearFase();

        $this->comoActor('admin')->get("/talento-humano/fases/{$fase->id}/cronograma")->assertOk();
        $this->put("/talento-humano/fases/{$fase->id}/cronograma", ['etapas' => $this->fechasCronograma(), 'accion' => 'borrador'])->assertForbidden();
        $this->assertFalse(DB::table('th_cronogramas')->where('fase_id', $fase->id)->exists());

        // Pero sí registra fases (HU-011A)
        $this->post('/talento-humano/fases', [
            'numero' => $fase->numero + 1,
            'fecha_inicio' => today()->addDays(200)->toDateString(),
            'fecha_fin' => today()->addDays(300)->toDateString(),
        ])->assertSessionHasNoErrors();
        $this->assertTrue(DB::table('th_fases')->where('numero', $fase->numero + 1)->exists());
    }

    public function test_lider_suple_al_gestor_solo_si_no_hay_gestor(): void
    {
        $fase = $this->crearFase();
        $lider = $this->actor('lider');

        // Con Gestor disponible: 403
        $this->actingAs($lider)->get("/talento-humano/fases/{$fase->id}/fichas")->assertForbidden();

        // Sin Gestor: entra (HU-017C, HU-019D)
        DB::table('role_user')->where('role_id', DB::table('roles')->where('slug', 'talentohumano.gestor')->value('id'))->delete();
        $this->actingAs($lider->fresh())->get("/talento-humano/fases/{$fase->id}/fichas")->assertOk();
        $this->get("/talento-humano/fases/{$fase->id}/cargos")->assertOk();
    }

    public function test_aprendiz_no_descarga_documentos_de_otro_aprendiz(): void
    {
        $fase = $this->crearFase();
        $convocatoria = $this->crearConvocatoria($fase);
        $otro = $this->cuenta('tp.01');
        $postulacion = $this->crearPostulacion($convocatoria, $otro->person_id);
        Storage::disk('local')->put('qa/hv.pdf', '%PDF-1.4 QA');
        $documento = DB::table('th_postulacion_documentos')->insertGetId([
            'postulacion_id' => $postulacion, 'tipo' => 'hoja_vida', 'ruta_archivo' => 'qa/hv.pdf', 'nombre_original' => 'hv.pdf', 'created_at' => now(), 'updated_at' => now(),
        ]);

        $intruso = $this->actor('aprendiz');
        $antes = $this->auditoriaDenegadaPara($intruso);
        $this->actingAs($intruso)->get("/talento-humano/aprendiz/documentos/{$documento}")->assertForbidden();
        $this->assertSame($antes + 1, $this->auditoriaDenegadaPara($intruso));

        // El dueño sí lo descarga
        $this->actingAs($otro)->get("/talento-humano/aprendiz/documentos/{$documento}")->assertOk();
    }

    public function test_visto_bueno_del_empalme_es_solo_del_gestor(): void
    {
        foreach (['admin', 'instructorTh'] as $actor) {
            $this->comoActor($actor)->post('/talento-humano/empalmes/999999/visto-bueno')->assertForbidden();
        }
        // El Gestor pasa el permiso y llega a la búsqueda del empalme
        $this->comoActor('gestor')->post('/talento-humano/empalmes/999999/visto-bueno')->assertNotFound();
    }

    public function test_actas_por_firmar_rechaza_a_quien_no_es_firmante(): void
    {
        $this->comoActor('instructor')->post('/talento-humano/actas-por-firmar/999999/firmar')->assertNotFound();
        $this->comoActor('sinRol')->get('/talento-humano/actas-por-firmar')->assertOk();
    }

    public function test_evaluador_sin_asignacion_no_ve_la_ficha_de_un_aspirante(): void
    {
        // HU-042B esc. 1, RN-064: el evaluador solo ve a los aspirantes que tiene asignados
        $fase = $this->crearFase();
        $convocatoria = $this->crearConvocatoria($fase);
        $postulacion = $this->crearPostulacion($convocatoria, $this->cuenta('tp.02')->person_id);

        $this->comoActor('psicologo')->get("/talento-humano/postulaciones/{$postulacion}")->assertForbidden();
        $this->comoActor('instructor')->get("/talento-humano/postulaciones/{$postulacion}")->assertForbidden();
        // El Gestor sí la ve (HU-032)
        $this->comoActor('gestor')->get("/talento-humano/postulaciones/{$postulacion}")->assertOk();
    }
}
