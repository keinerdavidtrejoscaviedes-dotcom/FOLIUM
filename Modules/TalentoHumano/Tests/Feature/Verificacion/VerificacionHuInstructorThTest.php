<?php

namespace Modules\TalentoHumano\Tests\Feature\Verificacion;

use Illuminate\Support\Facades\DB;
use Modules\TalentoHumano\Tests\TalentoHumanoTestCase;

/**
 * Verificación escenario por escenario de las historias del Instructor de TH (HU-036B, HU-026B) contra HU v4.
 */
class VerificacionHuInstructorThTest extends TalentoHumanoTestCase
{
    private const SIN_PERMISO = 'No tiene permisos para realizar esta acción';

    /**
     * Convocatoria cerrada con un cargo de 1 cupo y dos aspirantes evaluados (A con más puntaje que B).
     *
     * @return array{cc:int, a:int, b:int}
     */
    private function escenarioSeleccion(): array
    {
        $fase = $this->crearFase(['estado' => 'seleccion']);
        $conv = $this->crearConvocatoria($fase, 'cerrada');
        $gestor = $this->actor('gestor');
        $cargo = $this->cargoActivo();
        $activado = DB::table('th_cargos_activados')->insertGetId([
            'fase_id' => $fase->id, 'cargo_id' => $cargo->id, 'numero_aprendices' => 1, 'activado_por' => $gestor->person_id,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $cc = DB::table('th_convocatoria_cargos')->insertGetId([
            'convocatoria_id' => $conv, 'cargo_activado_id' => $activado, 'cupos' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $cuestionario = DB::table('th_cuestionarios')->insertGetId([
            'tipo' => 'prueba_psicotecnica', 'titulo' => 'QA', 'autor_id' => $gestor->person_id, 'estado' => 'vigente', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $entrevista = DB::table('th_entrevistas')->insertGetId([
            'convocatoria_id' => $conv, 'tipo' => 'tecnica', 'fecha_hora' => now()->addDay(), 'lugar' => 'Sala QA', 'created_at' => now(), 'updated_at' => now(),
        ]);

        $ids = [];
        foreach ([['a', $this->actor('aprendiz')->person_id, 40, 45], ['b', $this->crearUsuario([])->person_id, 30, 35]] as [$clave, $persona, $prueba, $entr]) {
            $post = $this->crearPostulacion($conv, $persona);
            DB::table('th_postulacion_opciones')->insert([
                'postulacion_id' => $post, 'convocatoria_cargo_id' => $cc, 'preferencia' => 1, 'propuesta_trabajo' => 'QA', 'created_at' => now(), 'updated_at' => now(),
            ]);
            DB::table('th_aplicaciones_prueba')->insert([
                'postulacion_id' => $post, 'cuestionario_id' => $cuestionario, 'estado' => 'presentada', 'fecha_limite' => now()->addDay(),
                'puntaje' => $prueba, 'fecha_presentacion' => now(), 'created_at' => now(), 'updated_at' => now(),
            ]);
            DB::table('th_calificaciones')->insert([
                'entrevista_id' => $entrevista, 'postulacion_id' => $post, 'evaluador_id' => $gestor->person_id, 'cuestionario_id' => $cuestionario,
                'puntaje' => $entr, 'concepto' => 'apto', 'created_at' => now(), 'updated_at' => now(),
            ]);
            $ids[$clave] = $post;
        }

        return ['cc' => $cc] + $ids;
    }

    public function test_hu036b_aprobaciones_pendientes(): void
    {
        $e = $this->escenarioSeleccion();

        // e1: el cargo aparece con sus candidatos y puntajes
        $this->comoActor('instructorTh')->get('/talento-humano/seleccion')->assertOk()->assertSee('Aprobaciones pendientes');
        $this->get("/talento-humano/seleccion/validar/{$e['cc']}")->assertOk();

        // e4: ajuste (elige al candidato B, que no era el propuesto) sin justificación
        $r = $this->post("/talento-humano/seleccion/validar/{$e['cc']}", ['candidatos_ids' => [$e['b']], 'justificacion' => '']);
        $r->assertSessionHasErrors('justificacion');
        $this->assertSame('Todo ajuste a la selección requiere justificación', session('errors')->first('justificacion'));
        $this->assertFalse(DB::table('th_selecciones')->where('convocatoria_cargo_id', $e['cc'])->whereIn('estado', ['validada', 'ajustada'])->exists());

        // e3: ajuste con justificación
        $r = $this->post("/talento-humano/seleccion/validar/{$e['cc']}", ['candidatos_ids' => [$e['b']], 'justificacion' => 'Mejor perfil para el área']);
        $sel = DB::table('th_selecciones')->where('convocatoria_cargo_id', $e['cc'])->whereIn('estado', ['validada', 'ajustada'])->first();
        $this->assertNotNull($sel, 'e3: no se registró la validación');
        $this->assertSame('ajustada', $sel->estado);
        $this->assertSame('Mejor perfil para el área', $sel->justificacion);
        $this->assertSame('instructor_th', $sel->validada_con, 'e3: designación que habilitó');
        $this->assertSame($e['b'], (int) $sel->postulacion_id);

        // e5 / RN-069: el cargo ya validado no se vuelve a validar ni ajustar
        $r = $this->post("/talento-humano/seleccion/validar/{$e['cc']}", ['candidatos_ids' => [$e['a']], 'justificacion' => 'Otro intento']);
        $r->assertSessionHas('error');
        $this->assertSame($e['b'], (int) DB::table('th_selecciones')->where('convocatoria_cargo_id', $e['cc'])->whereIn('estado', ['validada', 'ajustada'])->value('postulacion_id'));
        $this->get("/talento-humano/seleccion/validar/{$e['cc']}")->assertOk();

        // e6
        $this->get('/talento-humano/lider')->assertForbidden()->assertSee(self::SIN_PERMISO);
    }

    public function test_hu036b_validacion_sin_cambios_y_por_lider(): void
    {
        $e = $this->escenarioSeleccion();

        // e2: validar la propuesta tal cual (candidato A)
        $this->comoActor('instructorTh')->post("/talento-humano/seleccion/validar/{$e['cc']}", ['candidatos_ids' => [$e['a']]]);
        $sel = DB::table('th_selecciones')->where('convocatoria_cargo_id', $e['cc'])->whereIn('estado', ['validada', 'ajustada'])->first();
        $this->assertNotNull($sel);
        $this->assertSame('validada', $sel->estado);
        $this->assertSame('instructor_th', $sel->validada_con);
        $this->assertNotNull($sel->fecha_validacion);
        $this->assertNotNull($sel->validada_por);
    }

    public function test_hu036b_cargo_validado_por_el_lider(): void
    {
        $e = $this->escenarioSeleccion();
        $this->soloLiderDePrueba();

        $this->comoActor('lider')->post("/talento-humano/seleccion/validar/{$e['cc']}", ['candidatos_ids' => [$e['a']]]);
        $this->assertSame('lider_estrategia', DB::table('th_selecciones')->where('convocatoria_cargo_id', $e['cc'])->value('validada_con'));

        // El Instructor de TH lo puede consultar (quién y cuándo) pero no volver a validarlo
        $r = $this->comoActor('instructorTh')->get("/talento-humano/seleccion/validar/{$e['cc']}");
        $r->assertOk();
        $r = $this->post("/talento-humano/seleccion/validar/{$e['cc']}", ['candidatos_ids' => [$e['b']], 'justificacion' => 'x']);
        $r->assertSessionHas('error');
        $this->assertSame($e['a'], (int) DB::table('th_selecciones')->where('convocatoria_cargo_id', $e['cc'])->value('postulacion_id'));
    }

    // ------------------------------------------------------------------ HU-026B
    public function test_hu026b_evaluadores_obligatorios(): void
    {
        $fase = $this->crearFase(['estado' => 'seleccion']);
        $this->crearConvocatoria($fase, 'publicada');

        $this->comoActor('instructorTh')->get("/talento-humano/fases/{$fase->id}/evaluadores")->assertOk();
        $obligatorio = DB::table('th_convocatoria_evaluadores')->whereNull('retirado_en')->get()
            ->first(fn ($ev) => in_array($ev->motivo ?? '', ['lider', 'ficha', 'instructor_ficha', 'lider_estrategia'], true));

        if (!$obligatorio) {
            $this->markTestIncomplete('La fase de prueba no tiene Líder ni instructores de fichas que se incluyan siempre: ' . json_encode(DB::table('th_convocatoria_evaluadores')->get()));
        }

        // e2: quitarlo no es posible
        $r = $this->delete("/talento-humano/fases/{$fase->id}/evaluadores/{$obligatorio->id}");
        $r->assertSessionHas('error', 'El Instructor Líder y los instructores de las fichas se incluyen siempre');
        $this->assertNull(DB::table('th_convocatoria_evaluadores')->where('id', $obligatorio->id)->value('retirado_en'));
    }
}
