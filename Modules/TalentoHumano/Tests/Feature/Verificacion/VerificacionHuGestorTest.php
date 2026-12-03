<?php

namespace Modules\TalentoHumano\Tests\Feature\Verificacion;

use Illuminate\Support\Facades\DB;
use Modules\TalentoHumano\Tests\TalentoHumanoTestCase;

/** Historias del Gestor de Talento Humano del proceso de selección (HU-024A a HU-034) contra HU v4. */
class VerificacionHuGestorTest extends TalentoHumanoTestCase
{
    private const SIN_PERMISO = 'No tiene permisos para realizar esta acción';

    private function convocatoria(string $estado = 'cerrada'): array
    {
        $fase = $this->crearFase(['estado' => 'seleccion']);
        $conv = $this->crearConvocatoria($fase, $estado);

        return [$fase, $conv];
    }

    private function mensajes(): string
    {
        return implode(' | ', [...(session('errors')?->all() ?? []), (string) session('error'), (string) session('info'), (string) session('success')]);
    }

    public function test_hu024a_analisis_de_hoja_de_vida(): void
    {
        // e2: convocatoria abierta
        [, $abierta] = $this->convocatoria('publicada');
        $p1 = $this->crearPostulacion($abierta, $this->actor('aprendiz')->person_id);
        $this->comoActor('gestor')->post("/talento-humano/postulaciones/{$p1}/analisis", ['formacion' => 'Tecnólogo en sistemas', 'habilidades' => 'Comunicación'])
            ->assertSessionHas('error', 'El análisis de hojas de vida se habilita al cerrar la convocatoria.');

        // e3 incompleto y e1 exitoso, con la convocatoria cerrada
        [, $cerrada] = $this->convocatoria('cerrada');
        $p2 = $this->crearPostulacion($cerrada, $this->actor('aprendiz')->person_id);
        $this->post("/talento-humano/postulaciones/{$p2}/analisis", ['formacion' => '', 'habilidades' => ''])->assertSessionHasErrors(['formacion', 'habilidades']);
        $this->post("/talento-humano/postulaciones/{$p2}/analisis", ['formacion' => 'Tecnólogo en sistemas', 'habilidades' => 'Comunicación efectiva', 'observaciones' => 'Cumple'])->assertSessionHasNoErrors();
        $this->assertTrue(\Modules\TalentoHumano\Entities\AnalisisHv::where('postulacion_id', $p2)->exists(), 'e1 concepto guardado');

        // e4: sin pendientes
        $this->get('/talento-humano/postulaciones')->assertOk();
    }

    public function test_hu025a_habilitar_prueba(): void
    {
        [$fase, $conv] = $this->convocatoria('cerrada');
        $conAnalisis = $this->crearPostulacion($conv, $this->actor('aprendiz')->person_id);
        $sinAnalisis = $this->crearPostulacion($conv, $this->crearUsuario([])->person_id);
        DB::table('th_analisis_hv')->insert(['postulacion_id' => $conAnalisis, 'evaluador_id' => $this->actor('gestor')->person_id, 'formacion' => 'Tecnólogo', 'habilidades' => 'Comunicación', 'afinidad' => json_encode([]), 'created_at' => now(), 'updated_at' => now()]);
        $url = "/talento-humano/fases/{$fase->id}/prueba";
        $plazoValido = today()->addDays(14)->toDateString();

        $this->comoActor('gestor')->get($url)->assertOk()->assertSee('No hay una prueba psicotécnica disponible');
        // e5: sin prueba vigente
        $this->post($url, ['cuestionario_id' => 999999, 'plazo' => $plazoValido])->assertSessionHasErrors('cuestionario_id');
        $this->assertStringContainsString('No hay una prueba psicotécnica disponible. Solicítela al Evaluador psicológico', $this->mensajes());

        $prueba = DB::table('th_cuestionarios')->insertGetId(['tipo' => 'prueba_psicotecnica', 'titulo' => 'QA', 'autor_id' => $this->actor('psicologo')->person_id, 'version' => 1, 'estado' => 'vigente', 'created_at' => now(), 'updated_at' => now()]);
        // e3: sin plazo
        $this->post($url, ['cuestionario_id' => $prueba])->assertSessionHasErrors('plazo');
        $this->assertStringContainsString('Defina el plazo para presentar la prueba', $this->mensajes());
        // e4: fuera del cronograma
        $this->post($url, ['cuestionario_id' => $prueba, 'plazo' => today()->addDays(40)->toDateString()])->assertSessionHasErrors('plazo');
        $this->assertStringContainsString('El plazo debe estar dentro de las fechas del cronograma aprobado', $this->mensajes());
        // e1 y e2: solo se habilita a quien tiene análisis
        $this->post($url, ['cuestionario_id' => $prueba, 'plazo' => $plazoValido])->assertSessionHasNoErrors();
        $this->assertTrue(DB::table('th_aplicaciones_prueba')->where('postulacion_id', $conAnalisis)->where('estado', 'habilitada')->exists(), 'e1');
        $this->assertFalse(DB::table('th_aplicaciones_prueba')->where('postulacion_id', $sinAnalisis)->exists(), 'e2 no se habilita sin análisis');
        $this->get($url)->assertOk()->assertSee('El análisis de la hoja de vida es prerrequisito de la prueba psicotécnica');

        // HU-025B e2: la ficha del postulante no muestra respuestas ni puntaje
        DB::table('th_aplicaciones_prueba')->where('postulacion_id', $conAnalisis)->update(['estado' => 'presentada', 'puntaje' => 77.5, 'fecha_presentacion' => now()]);
        $html = $this->get("/talento-humano/postulaciones/{$conAnalisis}")->assertOk()->getContent();
        $this->assertStringNotContainsString('77.5', $html, 'HU-025B e2: el Gestor no ve el puntaje');
        $this->assertStringNotContainsString('77,5', $html);
        $this->get($url)->assertOk();
    }

    public function test_hu027_programar_entrevistas(): void
    {
        [$fase, $conv] = $this->convocatoria('cerrada');
        $aspirante = $this->crearPostulacion($conv, $this->actor('aprendiz')->person_id);
        $url = "/talento-humano/fases/{$fase->id}/entrevistas";
        $fecha = today()->addDays(17)->toDateString();
        $base = ['tipo' => 'tecnica', 'modalidad' => 'individual', 'postulaciones' => [$aspirante], 'fecha' => $fecha, 'hora' => '09:00', 'lugar' => 'Sala 1'];
        $this->comoActor('gestor')->get("/talento-humano/fases/{$fase->id}/evaluadores")->assertOk(); // incluye al Líder y a los instructores de las fichas
        $evaluadores = DB::table('th_convocatoria_evaluadores')->where('convocatoria_id', $conv)->where('tipo', 'tecnico')->pluck('person_id')->all();

        // e2: sin prueba presentada
        $this->post($url, $base + ['evaluadores' => $evaluadores])->assertSessionHasErrors('postulaciones');
        $this->assertStringContainsString('La prueba psicotécnica es prerrequisito obligatorio de la entrevista', $this->mensajes());
        $prueba = DB::table('th_cuestionarios')->insertGetId(['tipo' => 'prueba_psicotecnica', 'titulo' => 'QA', 'autor_id' => $this->actor('psicologo')->person_id, 'version' => 1, 'estado' => 'vigente', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('th_aplicaciones_prueba')->insert(['postulacion_id' => $aspirante, 'cuestionario_id' => $prueba, 'estado' => 'presentada', 'fecha_limite' => now()->addDay(), 'puntaje' => 50, 'fecha_presentacion' => now(), 'created_at' => now(), 'updated_at' => now()]);

        // e3: sin evaluador
        $this->post($url, $base)->assertSessionHasErrors('evaluadores');
        $this->assertStringContainsString('Asigne al menos un instructor técnico o al Instructor Líder', $this->mensajes());
        // e5: incompleto
        $this->post($url, ['tipo' => 'tecnica', 'modalidad' => 'individual'])->assertSessionHasErrors(['postulaciones', 'fecha', 'hora', 'lugar']);
        // e6: fecha fuera del cronograma
        $this->post($url, ['fecha' => today()->addDays(50)->toDateString(), 'evaluadores' => $evaluadores] + $base)->assertSessionHasErrors('fecha');
        $this->assertStringContainsString('La fecha debe estar dentro del rango de entrevistas del cronograma aprobado', $this->mensajes());
        // e4: la técnica siempre es individual
        // e1: programación exitosa
        if ($evaluadores) {
            $this->post($url, ['modalidad' => 'grupal', 'evaluadores' => $evaluadores] + $base)->assertSessionHasNoErrors();
            $e = DB::table('th_entrevistas')->where('convocatoria_id', $conv)->first();
            $this->assertSame('individual', $e->modalidad, 'e4 técnica individual');
            $this->assertSame(1, DB::table('th_entrevista_aspirantes')->where('entrevista_id', $e->id)->count());
        } else {
            $this->markTestIncomplete('Sin evaluadores técnicos en la convocatoria de prueba');
        }
        // e7: sin permiso
        foreach (['instructorTh', 'lider', 'psicologo', 'aprendiz'] as $a) {
            $this->comoActor($a)->post($url, $base)->assertForbidden();
        }
    }

    public function test_hu034_calcular_seleccion(): void
    {
        [$fase, $conv] = $this->convocatoria('cerrada');
        $this->comoActor('gestor')->get("/talento-humano/fases/{$fase->id}/seleccion")->assertOk();
        // e6/sin calificaciones: no calcula
        $this->post("/talento-humano/fases/{$fase->id}/seleccion/calcular")->assertSessionHas('error');
        // e7: sin permiso
        foreach (['instructorTh', 'psicologo', 'aprendiz'] as $a) {
            $this->comoActor($a)->post("/talento-humano/fases/{$fase->id}/seleccion/calcular")->assertForbidden();
        }
    }
}
