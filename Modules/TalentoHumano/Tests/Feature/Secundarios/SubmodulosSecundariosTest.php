<?php

namespace Modules\TalentoHumano\Tests\Feature\Secundarios;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Modules\TalentoHumano\Support\Instructores;
use Modules\TalentoHumano\Tests\TalentoHumanoTestCase;

/**
 * Submódulos y funciones fuera del flujo principal, por rol: catálogo (HU-003 a HU-005D), designaciones (HU-007A a D),
 * plantillas (HU-006), asignaciones (HU-009, HU-010, HU-015), alertas y correos (HU-008, HU-014), auditoría con filtros
 * y exportación (HU-002B), supervisión (HU-013A/B), pruebas psicotécnicas (HU-039), formatos de entrevista (HU-040),
 * catálogo de consulta (RF-019), evaluadores (HU-026) y vistas del portal del Aprendiz (HU-043 a HU-056).
 */
class SubmodulosSecundariosTest extends TalentoHumanoTestCase
{
    private function datosCargo(array $cambios = []): array
    {
        return $cambios + [
            'nombre' => 'Cargo de prueba automatizada',
            'nivel' => 'Equipo',
            'area_id' => DB::table('th_areas')->whereNull('deleted_at')->value('id'),
            'jefe_tipo' => 'alta_direccion',
            'jefe_inmediato_texto' => 'Gerencia General',
            'numero_aprendices' => 2,
        ];
    }

    // ---------------------------------------------------------------- Catálogo (Administrador)

    public function test_administrador_crea_edita_inactiva_reactiva_y_elimina_un_cargo(): void
    {
        $this->comoActor('admin')->get('/talento-humano/lider/catalogo/nuevo')->assertOk();

        $this->post('/talento-humano/lider/catalogo', $this->datosCargo())->assertRedirect()->assertSessionHasNoErrors();
        $cargo = DB::table('th_cargos')->where('nombre', 'Cargo de prueba automatizada')->first();
        $this->assertNotNull($cargo);
        $this->assertSame('activo', $cargo->estado);

        $this->get("/talento-humano/lider/catalogo/{$cargo->id}")->assertOk()->assertSee('Cargo de prueba automatizada');
        $this->get("/talento-humano/lider/catalogo/{$cargo->id}/editar")->assertOk();

        $this->put("/talento-humano/lider/catalogo/{$cargo->id}", $this->datosCargo(['numero_aprendices' => 4]))->assertSessionHasNoErrors();
        $this->assertSame(4, (int) DB::table('th_cargos')->where('id', $cargo->id)->value('numero_aprendices'));

        $this->patch("/talento-humano/lider/catalogo/{$cargo->id}/inactivar")->assertSessionHas('success');
        $this->assertSame('inactivo', DB::table('th_cargos')->where('id', $cargo->id)->value('estado'));
        $this->patch("/talento-humano/lider/catalogo/{$cargo->id}/reactivar")->assertSessionHas('success');
        $this->assertSame('activo', DB::table('th_cargos')->where('id', $cargo->id)->value('estado'));

        $this->delete("/talento-humano/lider/catalogo/{$cargo->id}")->assertRedirect(route('talentohumano.lider.catalogo.index'));
        $this->assertFalse(DB::table('th_cargos')->where('id', $cargo->id)->exists());

        $this->assertTrue(DB::table('audits')->where('auditable_id', $cargo->id)->where('event', 'deleted')->exists(), 'HU-002B: la eliminación no quedó auditada');
    }

    public function test_cargo_con_historial_no_se_elimina_solo_se_inactiva(): void
    {
        $cargo = $this->cargoActivo();
        DB::table('th_asignaciones')->insert([
            'person_id' => $this->actor('aprendiz')->person_id, 'cargo_id' => $cargo->id, 'fase_id' => $this->crearFase()->id,
            'estado' => 'finalizada', 'origen' => 'acta', 'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->comoActor('admin')->delete("/talento-humano/lider/catalogo/{$cargo->id}")->assertSessionHas('error');
        $this->assertTrue(DB::table('th_cargos')->where('id', $cargo->id)->exists());
    }

    public function test_catalogo_filtra_y_el_lider_solo_consulta(): void
    {
        $cargo = $this->cargoActivo();
        $this->comoActor('lider')->get('/talento-humano/lider/catalogo?q=' . urlencode($cargo->nombre))->assertOk()->assertSee($cargo->nombre);
        $this->get("/talento-humano/lider/catalogo/{$cargo->id}")->assertOk();
    }

    public function test_catalogo_de_consulta_para_roles_del_proceso(): void
    {
        $cargo = $this->cargoActivo();
        foreach (['gestor', 'psicologo', 'aprendiz', 'instructor'] as $actor) {
            $this->comoActor($actor)->get('/talento-humano/catalogo')->assertOk();
            $this->get("/talento-humano/catalogo/{$cargo->id}")->assertOk()->assertSee($cargo->nombre);
        }
        $this->comoActor('gestor')->get('/talento-humano/catalogo/999999')->assertNotFound();
    }

    // ---------------------------------------------------------------- Designaciones

    public function test_administrador_asigna_y_retira_una_designacion(): void
    {
        $persona = Instructores::designables()->pluck('id')
            ->first(fn ($id) => !DB::table('th_designaciones')->where('person_id', $id)->where('tipo', 'instructor_th')->whereNull('fecha_retiro')->exists());
        $this->assertNotNull($persona, 'No hay instructores designables en la base de prueba');

        $this->comoActor('admin')->get('/talento-humano/lider/designaciones')->assertOk();
        $this->post('/talento-humano/lider/designaciones', ['person_id' => $persona, 'tipo' => 'instructor_th', 'vigencia' => 'indefinida'])
            ->assertSessionHasNoErrors();
        $designacion = DB::table('th_designaciones')->where('person_id', $persona)->where('tipo', 'instructor_th')->whereNull('fecha_retiro')->first();
        $this->assertNotNull($designacion);

        // Repetida: rechazada (HU-007A)
        $this->post('/talento-humano/lider/designaciones', ['person_id' => $persona, 'tipo' => 'instructor_th', 'vigencia' => 'indefinida'])
            ->assertSessionHasErrors('person_id', null, 'designar');

        $this->patch("/talento-humano/lider/designaciones/{$designacion->id}/retirar", ['motivo' => 'Fin de la prueba automatizada'])
            ->assertSessionHasNoErrors();
        $this->assertNotNull(DB::table('th_designaciones')->where('id', $designacion->id)->value('fecha_retiro'), 'HU-007C: la designación no quedó retirada');
    }

    public function test_solo_puede_haber_un_lider_de_la_estrategia(): void
    {
        $persona = Instructores::designables()->pluck('id')->first(fn ($id) => $id != $this->actor('superLider')->person_id);

        $this->comoActor('admin')->post('/talento-humano/lider/designaciones', ['person_id' => $persona, 'tipo' => 'lider_estrategia', 'vigencia' => 'indefinida'])
            ->assertSessionHasErrors('tipo', null, 'designar');
    }

    public function test_administrador_asigna_varias_designaciones_a_la_vez(): void
    {
        $programa = DB::table('th_cargo_programas')->value('program_id');
        $persona = Instructores::designables()->pluck('id')
            ->first(fn ($id) => !DB::table('th_designaciones')->where('person_id', $id)->whereIn('tipo', ['instructor_th', 'instructor_tecnico'])->whereNull('fecha_retiro')->exists());
        $this->assertNotNull($persona, 'No hay instructores sin designaciones en la base de prueba');

        $this->comoActor('admin')->post('/talento-humano/lider/designaciones', [
            'person_id' => $persona, 'tipos' => ['instructor_th', 'instructor_tecnico'], 'program_id' => $programa, 'vigencia' => 'indefinida',
        ])->assertSessionHasNoErrors();
        $this->assertSame(2, DB::table('th_designaciones')->where('person_id', $persona)->whereNull('fecha_retiro')->whereIn('tipo', ['instructor_th', 'instructor_tecnico'])->count());

        // Sin marcar ninguna: rechazada
        $this->post('/talento-humano/lider/designaciones', ['person_id' => $persona, 'tipos' => [], 'vigencia' => 'indefinida'])
            ->assertSessionHasErrors('tipos', null, 'designar');
        // Con Líder vigente, marcarlo junto con otra no crea ninguna
        $this->post('/talento-humano/lider/designaciones', ['person_id' => $persona, 'tipos' => ['lider_estrategia', 'instructor_th'], 'vigencia' => 'indefinida'])
            ->assertSessionHasErrors('tipo', null, 'designar');
    }

    public function test_reasignar_permite_cambiar_la_designacion(): void
    {
        $programa = DB::table('th_cargo_programas')->value('program_id');
        $persona = Instructores::designables()->pluck('id')
            ->first(fn ($id) => !DB::table('th_designaciones')->where('person_id', $id)->whereNull('fecha_retiro')->exists());
        $this->assertNotNull($persona, 'No hay instructores sin designaciones en la base de prueba');

        $this->comoActor('admin')->post('/talento-humano/lider/designaciones', ['person_id' => $persona, 'tipo' => 'instructor_th', 'vigencia' => 'indefinida'])
            ->assertSessionHasNoErrors();
        $id = DB::table('th_designaciones')->where('person_id', $persona)->where('tipo', 'instructor_th')->whereNull('fecha_retiro')->value('id');

        // Sin cambios: rechazada
        $this->post("/talento-humano/lider/designaciones/{$id}/reasignar", ['tipo' => 'instructor_th', 'motivo' => 'QA'])
            ->assertSessionHasErrors('person_id', null, 'reasignar');
        // A Líder habiendo uno vigente: rechazada
        $this->post("/talento-humano/lider/designaciones/{$id}/reasignar", ['tipo' => 'lider_estrategia', 'motivo' => 'QA'])
            ->assertSessionHasErrors('tipo', null, 'reasignar');

        // Mismo instructor, otra designación
        $this->post("/talento-humano/lider/designaciones/{$id}/reasignar", ['tipo' => 'instructor_tecnico', 'program_id' => $programa, 'motivo' => 'Cambio de función'])
            ->assertSessionHasNoErrors();
        $this->assertNotNull(DB::table('th_designaciones')->where('id', $id)->value('fecha_retiro'), 'La designación anterior no quedó en el historial');
        $this->assertTrue(DB::table('th_designaciones')->where('person_id', $persona)->where('tipo', 'instructor_tecnico')
            ->where('program_id', $programa)->whereNull('fecha_retiro')->exists(), 'No se creó la nueva designación');
    }

    public function test_designacion_tecnica_exige_programa_y_solo_instructores(): void
    {
        $this->comoActor('admin');
        $this->post('/talento-humano/lider/designaciones', ['person_id' => Instructores::designables()->value('id'), 'tipo' => 'instructor_tecnico', 'vigencia' => 'indefinida'])
            ->assertSessionHasErrors('program_id', null, 'designar');
        $this->post('/talento-humano/lider/designaciones', ['person_id' => $this->actor('aprendiz')->person_id, 'tipo' => 'instructor_th', 'vigencia' => 'indefinida'])
            ->assertSessionHasErrors('person_id', null, 'designar');
    }

    // ---------------------------------------------------------------- Plantillas de acta

    public function test_plantillas_se_listan_y_consultan(): void
    {
        $id = $this->plantillaId();
        $this->comoActor('admin')->get('/talento-humano/lider/plantillas')->assertOk();
        $this->get('/talento-humano/lider/plantillas/nueva')->assertOk();
        $this->get("/talento-humano/lider/plantillas/{$id}")->assertOk();
        $this->get("/talento-humano/lider/plantillas/{$id}/editar")->assertOk();
        $this->comoActor('lider')->get("/talento-humano/lider/plantillas/{$id}")->assertOk();
    }

    // ---------------------------------------------------------------- Asignaciones

    public function test_lider_suspende_y_reactiva_una_asignacion_con_justificacion(): void
    {
        $asignacion = DB::table('th_asignaciones')->insertGetId([
            'person_id' => $this->cuenta('tp.04')->person_id, 'cargo_id' => $this->cargoActivo()->id, 'fase_id' => $this->crearFase()->id,
            'estado' => 'vigente', 'origen' => 'acta', 'fecha_inicio' => today(), 'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->comoActor('lider')->get('/talento-humano/lider/asignaciones')->assertOk();
        $this->get("/talento-humano/lider/asignaciones/{$asignacion}")->assertOk();

        // Sin justificación: no cambia (HU-009C)
        $this->patch("/talento-humano/lider/asignaciones/{$asignacion}/suspender", [])->assertSessionHasErrors('justificacion', null, 'suspender');
        $this->assertSame('vigente', DB::table('th_asignaciones')->where('id', $asignacion)->value('estado'));

        $this->patch("/talento-humano/lider/asignaciones/{$asignacion}/suspender", ['justificacion' => 'Prueba QA'])->assertSessionHasNoErrors();
        $this->assertSame('suspendida', DB::table('th_asignaciones')->where('id', $asignacion)->value('estado'));

        // Transición no permitida: suspender una suspendida → 409
        $this->patch("/talento-humano/lider/asignaciones/{$asignacion}/suspender", ['justificacion' => 'Otra vez'])->assertStatus(409);

        $this->patch("/talento-humano/lider/asignaciones/{$asignacion}/reactivar", ['justificacion' => 'Prueba QA'])->assertSessionHasNoErrors();
        $this->assertSame('vigente', DB::table('th_asignaciones')->where('id', $asignacion)->value('estado'));
    }

    public function test_carga_masiva_plantilla_y_archivo_invalido(): void
    {
        $this->crearFase();
        $this->comoActor('admin')->get('/talento-humano/lider/asignaciones/carga-masiva')->assertOk();
        $this->get('/talento-humano/lider/asignaciones/inicial')->assertOk();

        $plantilla = $this->get('/talento-humano/lider/asignaciones/carga-masiva/plantilla')->assertOk();
        $this->assertStringContainsString('spreadsheetml', $plantilla->headers->get('Content-Type'));

        $this->post('/talento-humano/lider/asignaciones/carga-masiva/validar', [])->assertSessionHasErrors('archivo');
        $this->post('/talento-humano/lider/asignaciones/carga-masiva/validar', ['archivo' => UploadedFile::fake()->create('datos.csv', 10, 'text/csv')])
            ->assertSessionHasErrors('archivo');
    }

    // ---------------------------------------------------------------- Alertas, correos y SICEFA

    public function test_alertas_se_marcan_leidas_y_los_correos_se_reintentan(): void
    {
        $alerta = DB::table('th_alertas')->insertGetId(['tipo' => 'qa', 'titulo' => 'Alerta QA', 'created_at' => now(), 'updated_at' => now()]);
        $correo = DB::table('th_notificaciones_fallidas')->insertGetId([
            'destinatarios' => json_encode(['qa@folium.test']), 'asunto' => 'Correo QA', 'cuerpo' => 'Cuerpo', 'error' => 'SMTP', 'intentos' => 3,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->comoActor('admin')->get('/talento-humano/lider/alertas')->assertOk()->assertSee('Alerta QA');
        $this->get('/talento-humano/lider/alertas?vista=sin-leer')->assertOk();

        $this->patch("/talento-humano/lider/alertas/{$alerta}/leida")->assertRedirect();
        $this->assertNotNull(DB::table('th_alertas')->where('id', $alerta)->value('leida_en'));

        $this->patch('/talento-humano/lider/alertas/leidas')->assertRedirect();
        $this->assertSame(0, DB::table('th_alertas')->whereNull('leida_en')->count());

        $this->post("/talento-humano/lider/alertas/correos/{$correo}/reintentar")->assertRedirect();
        $this->assertNotNull(DB::table('th_notificaciones_fallidas')->where('id', $correo)->value('entregada_en'), 'HU-014: el reintento exitoso no marcó el correo como entregado');

        $this->post('/talento-humano/lider/alertas/sicefa/probar')->assertRedirect();
    }

    // ---------------------------------------------------------------- Auditoría

    public function test_auditoria_filtra_y_exporta(): void
    {
        $this->comoActor('superLider')->get('/talento-humano/lider/auditoria')->assertOk();
        $this->get('/talento-humano/lider/auditoria?origen=Rol&q=yina&desde=' . today()->subYear()->toDateString() . '&hasta=' . today()->toDateString())->assertOk();

        $exportacion = $this->get('/talento-humano/lider/auditoria/exportar')->assertOk();
        $this->assertStringContainsString('spreadsheetml', $exportacion->headers->get('Content-Type'));
        $this->assertStringContainsString('auditoria_folium_', $exportacion->headers->get('Content-Disposition'));
    }

    // ---------------------------------------------------------------- Supervisión y tablero

    public function test_tablero_y_supervision_del_submodulo_lider(): void
    {
        foreach (['admin', 'lider'] as $actor) {
            $this->comoActor($actor)->get('/talento-humano/lider')->assertOk();
            $this->get('/talento-humano/lider/supervision')->assertOk();
            $this->get('/talento-humano/lider/supervision/empalmes')->assertOk();
            $this->get('/talento-humano/lider/supervision/actas')->assertOk();
            $this->get('/talento-humano/lider/aprobaciones')->assertOk();
        }
    }

    // ---------------------------------------------------------------- Pruebas psicotécnicas

    public function test_psicologo_crea_publica_e_inactiva_la_prueba(): void
    {
        $this->comoActor('psicologo')->get('/talento-humano/pruebas-psicotecnicas')->assertOk();
        $this->get('/talento-humano/pruebas-psicotecnicas/crear')->assertOk();

        $this->post('/talento-humano/pruebas-psicotecnicas', [
            'titulo' => 'Prueba QA',
            'preguntas' => [
                ['tipo' => 'abierta', 'enunciado' => 'Describa una situación de trabajo en equipo', 'puntaje_maximo' => 10],
            ],
        ])->assertRedirect()->assertSessionHasNoErrors();

        $prueba = DB::table('th_cuestionarios')->where('titulo', 'Prueba QA')->first();
        $this->assertNotNull($prueba);
        $this->assertSame('borrador', $prueba->estado);
        $this->assertSame(1, DB::table('th_cuestionario_preguntas')->where('cuestionario_id', $prueba->id)->count());

        $this->get("/talento-humano/pruebas-psicotecnicas/{$prueba->id}")->assertOk()->assertSee('Prueba QA');
        $this->get("/talento-humano/pruebas-psicotecnicas/{$prueba->id}/editar")->assertOk();

        $this->patch("/talento-humano/pruebas-psicotecnicas/{$prueba->id}/estado", ['estado' => 'vigente'])->assertSessionHas('success');
        $this->assertSame('vigente', DB::table('th_cuestionarios')->where('id', $prueba->id)->value('estado'));

        $this->patch("/talento-humano/pruebas-psicotecnicas/{$prueba->id}/estado", ['estado' => 'eliminada'])->assertSessionHasErrors('estado');

        // El Gestor apoya el diseño (HU-039C)
        $this->comoActor('gestor')->get("/talento-humano/pruebas-psicotecnicas/{$prueba->id}")->assertOk();
    }

    // ---------------------------------------------------------------- Formatos de entrevista y evaluadores

    public function test_formatos_de_entrevista_por_evaluador(): void
    {
        $this->comoActor('psicologo')->get('/talento-humano/formato-entrevista')->assertOk();
        $this->comoActor('instructor')->get('/talento-humano/entrevistas/formato')->assertOk();
        $this->get('/talento-humano/entrevistas')->assertOk();
    }

    public function test_evaluadores_de_la_convocatoria(): void
    {
        $fase = $this->crearFase();
        $this->crearConvocatoria($fase);
        // «Evaluadores» lleva a la página de la fase actual
        $this->comoActor('gestor')->get('/talento-humano/evaluadores')->assertRedirect();
        $this->get("/talento-humano/fases/{$fase->id}/evaluadores")->assertOk();
        $this->comoActor('instructorTh')->get("/talento-humano/fases/{$fase->id}/evaluadores")->assertOk();
    }

    // ---------------------------------------------------------------- Postulaciones y selección (consultas)

    public function test_consultas_de_postulaciones_y_seleccion(): void
    {
        $this->comoActor('gestor')->get('/talento-humano/postulaciones')->assertOk();
        $this->comoActor('instructorTh')->get('/talento-humano/seleccion')->assertOk();
        $this->comoActor('lider')->get('/talento-humano/seleccion/reubicaciones')->assertOk();
        $this->comoActor('gestor')->get('/talento-humano/empalmes')->assertOk();
        $this->comoActor('gestor')->get('/talento-humano/fases')->assertOk();
    }

    // ---------------------------------------------------------------- Portal del Aprendiz

    public function test_portal_del_aprendiz_sin_proceso_abierto(): void
    {
        $this->comoActor('aprendiz');
        foreach (['', '/cronograma', '/convocatoria', '/postularme', '/mi-postulacion', '/prueba', '/acta', '/empalme', '/satisfaccion', '/cargo'] as $seccion) {
            $codigo = $this->get('/talento-humano/aprendiz' . $seccion)->getStatusCode();
            $this->assertContains($codigo, [200, 302], "/aprendiz{$seccion} respondió {$codigo}");
        }
    }
}
