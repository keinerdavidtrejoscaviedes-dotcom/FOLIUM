<?php

namespace Modules\TalentoHumano\Tests\Feature\Verificacion;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Modules\TalentoHumano\Tests\TalentoHumanoTestCase;

/** Historias del Psicólogo (HU-039A/B, HU-040A/B) contra HU v4. */
class VerificacionHuPsicologoTest extends TalentoHumanoTestCase
{
    private const SIN_PERMISO = 'No tiene permisos para realizar esta acción';

    private function pregunta(array $extra = []): array
    {
        return $extra + ['tipo' => 'seleccion', 'enunciado' => '¿Cómo reacciona ante la presión?', 'opciones' => [['texto' => 'Con calma', 'puntaje' => 10], ['texto' => 'Con estrés', 'puntaje' => 0]]];
    }

    public function test_hu039a_crear_prueba(): void
    {
        $this->comoActor('psicologo');
        // e1
        $this->post('/talento-humano/pruebas-psicotecnicas', ['titulo' => 'Prueba HU', 'preguntas' => [$this->pregunta()]])->assertSessionHas('success', 'Prueba guardada correctamente.');
        $p = DB::table('th_cuestionarios')->where('titulo', 'Prueba HU')->first();
        $this->assertSame(1, (int) $p->version, 'e1 versión 1');
        // e2 sin opciones
        $r = $this->post('/talento-humano/pruebas-psicotecnicas', ['titulo' => 'Sin opciones', 'preguntas' => [$this->pregunta(['opciones' => []])]]);
        $r->assertSessionHasErrors();
        $this->assertStringContainsString('Agregue las opciones de respuesta de la pregunta', implode(' ', session('errors')->all()), 'e2');
        $this->assertFalse(DB::table('th_cuestionarios')->where('titulo', 'Sin opciones')->exists());
        // e3 sin puntaje
        $r = $this->post('/talento-humano/pruebas-psicotecnicas', ['titulo' => 'Sin puntaje', 'preguntas' => [$this->pregunta(['opciones' => [['texto' => 'A', 'puntaje' => ''], ['texto' => 'B', 'puntaje' => '']]])]]);
        $this->assertStringContainsString('Asigne un puntaje a la pregunta', implode(' ', session('errors')->all()), 'e3');
        // e4 y e5 imagen no permitida / excedida
        foreach ([UploadedFile::fake()->create('doc.pdf', 10, 'application/pdf'), UploadedFile::fake()->image('grande.png')->size(6000)] as $i => $archivo) {
            $r = $this->post('/talento-humano/pruebas-psicotecnicas', ['titulo' => "Imagen {$i}", 'preguntas' => [$this->pregunta(['imagen' => $archivo])]]);
            $this->assertStringContainsString('Solo se permiten imágenes de hasta 5 MB', implode(' ', session('errors')->all()), 'e4/e5 #' . $i);
        }
        // e6 sin rol
        foreach (['instructorTh', 'lider', 'aprendiz', 'sinRol'] as $a) {
            $this->comoActor($a)->get('/talento-humano/pruebas-psicotecnicas')->assertForbidden();
        }
        $this->comoActor('gestor')->get('/talento-humano/pruebas-psicotecnicas')->assertOk(); // el Gestor la apoya (HU-039C)
    }

    public function test_hu039b_editar_prueba(): void
    {
        $this->comoActor('psicologo');
        $this->post('/talento-humano/pruebas-psicotecnicas', ['titulo' => 'Edicion', 'preguntas' => [$this->pregunta()]]);
        $p = DB::table('th_cuestionarios')->where('titulo', 'Edicion')->first();
        $mod = ['titulo' => 'Edicion', 'preguntas' => [$this->pregunta(['enunciado' => 'Otra pregunta distinta'])]];

        // e3 sin cambios
        $this->put("/talento-humano/pruebas-psicotecnicas/{$p->id}", ['titulo' => 'Edicion', 'preguntas' => [$this->pregunta()]])->assertSessionHas('info');
        $this->assertStringContainsString('No se detectaron cambios', session('info'));
        $this->assertSame(1, DB::table('th_cuestionarios')->where('titulo', 'Edicion')->count());
        // e2 sin respuestas: actualiza directo
        $this->put("/talento-humano/pruebas-psicotecnicas/{$p->id}", $mod)->assertSessionHasNoErrors();
        $this->assertSame(1, DB::table('th_cuestionarios')->where('titulo', 'Edicion')->count(), 'e2 sin versión nueva');
        $this->assertSame('Otra pregunta distinta', DB::table('th_cuestionario_preguntas')->where('cuestionario_id', $p->id)->value('enunciado'));

        // e1 con respuestas: nueva versión, la anterior queda con sus resultados
        $conv = $this->crearConvocatoria($this->crearFase(['estado' => 'seleccion']), 'publicada');
        $post = $this->crearPostulacion($conv, $this->actor('aprendiz')->person_id);
        DB::table('th_aplicaciones_prueba')->insert(['postulacion_id' => $post, 'cuestionario_id' => $p->id, 'estado' => 'presentada', 'fecha_limite' => now()->addDay(), 'puntaje' => 5, 'fecha_presentacion' => now(), 'created_at' => now(), 'updated_at' => now()]);
        $this->put("/talento-humano/pruebas-psicotecnicas/{$p->id}", ['titulo' => 'Edicion', 'preguntas' => [$this->pregunta(['enunciado' => 'Tercera versión'])]])->assertSessionHasNoErrors();
        $nueva = DB::table('th_cuestionarios')->where('version_anterior_id', $p->id)->first();
        $this->assertNotNull($nueva, 'e1 nueva versión');
        $this->assertSame(2, (int) $nueva->version);
        $this->assertSame(1, DB::table('th_aplicaciones_prueba')->where('cuestionario_id', $p->id)->count(), 'e1 conserva resultados con su versión');
    }

    public function test_hu040_formato_propio_del_psicologo(): void
    {
        $this->comoActor('psicologo');
        $this->get('/talento-humano/formato-entrevista')->assertOk();
        // e3 sin puntaje, e4 puntaje no numérico
        $r = $this->put('/talento-humano/formato-entrevista', ['preguntas' => [['enunciado' => 'Presentación personal', 'puntaje_maximo' => '']]]);
        $this->assertStringContainsString('Asigne un puntaje numérico a la pregunta', implode(' ', session('errors')->all()), 'HU-040A e3');
        $r = $this->put('/talento-humano/formato-entrevista', ['preguntas' => [['enunciado' => 'Presentación personal', 'puntaje_maximo' => 'abc']]]);
        $this->assertStringContainsString('El puntaje debe ser un número', implode(' ', session('errors')->all()), 'HU-040A e4');
        // e1 guarda
        $this->put('/talento-humano/formato-entrevista', ['preguntas' => [['enunciado' => 'Presentación personal', 'puntaje_maximo' => 20]]])->assertSessionHasNoErrors();
        $f = DB::table('th_cuestionarios')->where('tipo', 'entrevista_psicologica')->where('autor_id', $this->actor('psicologo')->person_id)->first();
        $this->assertNotNull($f, 'HU-040A e1');
        // HU-040B e2 sin calificaciones: actualiza directo; sin cambios: aviso
        $this->put('/talento-humano/formato-entrevista', ['preguntas' => [['enunciado' => 'Presentación personal', 'puntaje_maximo' => 20]]])->assertSessionHas('info');
        $this->put('/talento-humano/formato-entrevista', ['preguntas' => [['enunciado' => 'Actitud', 'puntaje_maximo' => 30]]])->assertSessionHasNoErrors();
        $this->assertSame(1, DB::table('th_cuestionarios')->where('tipo', 'entrevista_psicologica')->where('autor_id', $f->autor_id)->count());
        // HU-040A: ítems base de la entrevista
        $this->get('/talento-humano/formato-entrevista')->assertOk();
        // Un instructor no entra al formato del psicólogo
        $this->comoActor('instructor')->get('/talento-humano/formato-entrevista')->assertForbidden();
    }
}
