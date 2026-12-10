<?php

namespace Modules\TalentoHumano\Tests\Feature\Verificacion;

use Illuminate\Support\Facades\DB;
use Modules\TalentoHumano\Entities\Fase;
use Modules\TalentoHumano\Tests\TalentoHumanoTestCase;

/** HU-041A/B y HU-042B: calificación de entrevistas por los evaluadores (psicólogo e instructor técnico). */
class VerificacionHuCalificacionTest extends TalentoHumanoTestCase
{
    private function escenario(string $tipo = 'psicologica'): array
    {
        $fase = $this->crearFase(['estado' => 'seleccion']);
        $conv = $this->crearConvocatoria($fase, 'publicada');
        $aspirante = $this->crearPostulacion($conv, $this->actor('aprendiz')->person_id);
        $entrevista = DB::table('th_entrevistas')->insertGetId(['convocatoria_id' => $conv, 'tipo' => $tipo, 'modalidad' => 'individual', 'fecha_hora' => now()->addDay(), 'lugar' => 'Sala QA', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('th_entrevista_aspirantes')->insert(['entrevista_id' => $entrevista, 'postulacion_id' => $aspirante, 'created_at' => now(), 'updated_at' => now()]);

        return [$conv, $aspirante, $entrevista];
    }

    /** El Psicólogo califica con una sola nota de 0 a 10 y un comentario; el formato se prepara solo al abrir su pantalla. */
    private function formatoDelPsicologo(): object
    {
        $this->comoActor('psicologo')->get('/talento-humano/formato-entrevista')->assertOk();

        return DB::table('th_cuestionarios')->where('tipo', 'entrevista_psicologica')->where('autor_id', $this->actor('psicologo')->person_id)->where('estado', 'vigente')->first();
    }

    public function test_hu041a_psicologo_califica(): void
    {
        [$conv, $asp, $ent] = $this->escenario();
        $f = $this->formatoDelPsicologo();
        $preguntas = DB::table('th_cuestionario_preguntas')->where('cuestionario_id', $f->id)->orderBy('orden')->pluck('id')->all();
        DB::table('th_entrevista_evaluadores')->insert(['entrevista_id' => $ent, 'person_id' => $this->actor('psicologo')->person_id, 'created_at' => now(), 'updated_at' => now()]);
        $url = "/talento-humano/entrevistas/{$ent}/calificar/{$asp}";
        $this->get($url)->assertOk();

        $this->assertCount(1, $preguntas, 'el Psicólogo califica con una sola nota');
        // e2 sin nota, o con una nota fuera de 0 a 10
        $this->post($url, ['cuestionario_id' => $f->id, 'puntajes' => [], 'observaciones' => 'Bien'])->assertSessionHasErrors();
        $this->post($url, ['cuestionario_id' => $f->id, 'puntajes' => [$preguntas[0] => 11], 'observaciones' => 'Bien'])->assertSessionHasErrors();
        // e3 sin comentario
        $this->post($url, ['cuestionario_id' => $f->id, 'puntajes' => [$preguntas[0] => 8.5], 'observaciones' => ''])->assertSessionHasErrors('observaciones');
        $this->assertFalse(DB::table('th_calificaciones')->where('postulacion_id', $asp)->exists(), 'no se guarda incompleta');
        // e1 exitosa: nota 8.5 de 10 => 85 sobre 100; umbral 60 => apto
        $this->post($url, ['cuestionario_id' => $f->id, 'puntajes' => [$preguntas[0] => 8.5], 'observaciones' => 'Buen perfil'])->assertSessionHasNoErrors();
        $c = DB::table('th_calificaciones')->where('postulacion_id', $asp)->first();
        $this->assertEquals(85.0, (float) $c->puntaje, 'e1 escala 0-100');
        $this->assertSame('apto', $c->concepto);

        // HU-041B e2: ya calificó, ve las de los demás (solo lectura); e1: antes no las ve
        $otro = $this->actor('instructor')->person_id;
        DB::table('th_entrevista_evaluadores')->insert(['entrevista_id' => $ent, 'person_id' => $otro, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('th_calificaciones')->insert(['entrevista_id' => $ent, 'postulacion_id' => $asp, 'evaluador_id' => $otro, 'cuestionario_id' => $f->id, 'puntaje' => 50, 'concepto' => 'no_apto', 'observaciones' => 'OBS-DEL-OTRO', 'created_at' => now(), 'updated_at' => now()]);
        $this->get($url)->assertOk()->assertSee('OBS-DEL-OTRO');
        DB::table('th_calificaciones')->where('postulacion_id', $asp)->where('evaluador_id', $this->actor('psicologo')->person_id)->delete();
        $this->get($url)->assertOk()->assertDontSee('OBS-DEL-OTRO');
    }

    /** El aviso del peso de la calificación se redacta según haya uno o varios evaluadores. */
    public function test_aviso_del_peso_segun_el_numero_de_evaluadores(): void
    {
        [, $asp, $ent] = $this->escenario();
        DB::table('th_entrevista_evaluadores')->insert(['entrevista_id' => $ent, 'person_id' => $this->actor('psicologo')->person_id, 'created_at' => now(), 'updated_at' => now()]);
        $url = "/talento-humano/entrevistas/{$ent}/calificar/{$asp}";

        $this->comoActor('psicologo')->get($url)->assertOk()
            ->assertSee('por ahora usted es el único evaluador asignado a este aspirante')
            ->assertDontSee('sus 1 evaluador');

        DB::table('th_entrevista_evaluadores')->insert(['entrevista_id' => $ent, 'person_id' => $this->actor('instructor')->person_id, 'created_at' => now(), 'updated_at' => now()]);
        $this->get($url)->assertOk()->assertSee('se reparte por igual entre sus 2 evaluadores');
    }

    /** «Mis entrevistas» nombra la fase de las entrevistas que lista, no la de la convocatoria más reciente. */
    public function test_mis_entrevistas_nombra_la_fase_de_lo_que_lista(): void
    {
        [$conv, , $ent] = $this->escenario();
        $psicologo = $this->actor('psicologo')->person_id;
        DB::table('th_entrevista_evaluadores')->insert(['entrevista_id' => $ent, 'person_id' => $psicologo, 'created_at' => now(), 'updated_at' => now()]);
        $fase = Fase::find(DB::table('th_convocatorias')->where('id', $conv)->value('fase_id'));
        // Convocatoria más reciente de otra fase, sin entrevistas del Psicólogo
        [$convAjena, , $entAjena] = $this->escenario();
        $faseAjena = Fase::find(DB::table('th_convocatorias')->where('id', $convAjena)->value('fase_id'));

        $this->comoActor('psicologo')->get('/talento-humano/entrevistas')->assertOk()
            ->assertSee("en la convocatoria de la {$fase->nombre()} (HU-042)")
            ->assertDontSee("en la convocatoria de la {$faseAjena->nombre()}");

        // Con entrevistas de dos fases no se nombra una sola
        DB::table('th_entrevista_evaluadores')->insert(['entrevista_id' => $entAjena, 'person_id' => $psicologo, 'created_at' => now(), 'updated_at' => now()]);
        $this->get('/talento-humano/entrevistas')->assertOk()->assertSee('en las convocatorias en curso (HU-042)');
    }

    public function test_hu041a_quien_no_es_evaluador_y_psicologo_en_tecnica(): void
    {
        [$conv, $asp, $ent] = $this->escenario('psicologica');
        // e5: instructor no convocado
        $this->comoActor('instructor')->get("/talento-humano/entrevistas/{$ent}/calificar/{$asp}")->assertForbidden()->assertSee('No está asignado como evaluador de esta entrevista');
        // e6: psicólogo en entrevista técnica
        [, $aspT, $entT] = $this->escenario('tecnica');
        $this->comoActor('psicologo')->get("/talento-humano/entrevistas/{$entT}/calificar/{$aspT}")->assertForbidden()
            ->assertSee('La entrevista técnica la califican solo los instructores técnicos convocados o el Instructor Líder');
    }

    public function test_hu042b_mis_entrevistas(): void
    {
        [$conv, $asp, $ent] = $this->escenario();
        // e3 sin entrevistas asignadas
        $this->comoActor('psicologo')->get('/talento-humano/entrevistas')->assertOk()->assertSee('No tiene entrevistas asignadas');
        // e1 con entrevista asignada
        DB::table('th_entrevista_evaluadores')->insert(['entrevista_id' => $ent, 'person_id' => $this->actor('psicologo')->person_id, 'created_at' => now(), 'updated_at' => now()]);
        $this->get('/talento-humano/entrevistas')->assertOk()->assertDontSee('No tiene entrevistas asignadas');
        // e2 aspirante no asignado
        [, $otroAsp, $otraEnt] = $this->escenario();
        $this->get("/talento-humano/entrevistas/{$otraEnt}/calificar/{$otroAsp}")->assertForbidden();
        // e4 convocatoria finalizada: ya no ve los datos del aspirante
        DB::table('th_convocatorias')->where('id', $conv)->update(['estado' => 'finalizada']);
        $this->get("/talento-humano/entrevistas/{$ent}/calificar/{$asp}")->assertRedirect('/talento-humano/entrevistas');
    }
}
