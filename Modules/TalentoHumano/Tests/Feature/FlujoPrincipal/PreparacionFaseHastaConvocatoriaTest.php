<?php

namespace Modules\TalentoHumano\Tests\Feature\FlujoPrincipal;

use Illuminate\Support\Facades\DB;
use Modules\TalentoHumano\Services\FaseService;
use Modules\TalentoHumano\Tests\TalentoHumanoTestCase;

/**
 * Flujo principal, función 1 del SRS (activar cargos para la siguiente fase), de punta a punta y por HTTP:
 *
 *   Gestor registra la fase (HU-011C) → selecciona fichas (HU-017A) → activa cargos (HU-019B)
 *   → cronograma en borrador (HU-020A) → lo envía a aprobación (HU-020B)
 *   → Instructor Líder lo rechaza con motivo (HU-035B) → Gestor corrige y reenvía
 *   → Instructor Líder lo aprueba (HU-035A) → Gestor publica la convocatoria (HU-022A, HU-022B)
 *   → el Aprendiz de una ficha habilitada ve la convocatoria y el cronograma (HU-043, HU-044).
 */
class PreparacionFaseHastaConvocatoriaTest extends TalentoHumanoTestCase
{
    public function test_flujo_completo_de_preparacion_de_la_fase(): void
    {
        $gestor = $this->actor('gestor');
        $lider = $this->actor('lider');

        // 1. Registrar la fase (HU-011C)
        $numero = (int) DB::table('th_fases')->max('numero') + 500;
        $this->actingAs($gestor)->post('/talento-humano/fases', [
            'numero' => $numero,
            'fecha_inicio' => today()->addDay()->toDateString(),
            'fecha_fin' => today()->addDays(200)->toDateString(),
        ])->assertRedirect()->assertSessionHasNoErrors();

        $fase = DB::table('th_fases')->where('numero', $numero)->first();
        $this->assertNotNull($fase, 'La fase no se registró');
        $this->assertSame('planeacion', $fase->estado);
        $this->assertTrue(DB::table('audits')->where('event', 'fase_registrada')->where('auditable_id', $fase->id)->exists(), 'HU-002B: la fase registrada no quedó en la auditoría');

        $this->get("/talento-humano/fases/{$fase->id}")->assertOk();

        // 2. Fichas de la fase (HU-017A): una tecnólogo presencial con programa, trimestre y aprendices
        $ficha = app(FaseService::class)->fichasDisponibles()
            ->first(fn ($f) => !$f->sin_programa && !$f->sin_trimestre && ($f->aprendices ?? 0) > 0
                && DB::table('th_cargo_programas as cp')->join('th_cargos as c', 'c.id', '=', 'cp.cargo_id')
                    ->where('cp.program_id', $f->program_id)->where('c.estado', 'activo')->whereNull('c.deleted_at')->whereNotNull('c.area_id')->exists());
        $this->assertNotNull($ficha, 'El dump no tiene una ficha completa con cargos compatibles para el flujo');

        $this->get("/talento-humano/fases/{$fase->id}/fichas")->assertOk();
        $this->put("/talento-humano/fases/{$fase->id}/fichas", ['fichas' => [$ficha->id]])
            ->assertRedirect("/talento-humano/fases/{$fase->id}/fichas")->assertSessionHasNoErrors();
        $this->assertTrue(DB::table('th_fase_fichas')->where('fase_id', $fase->id)->where('course_id', $ficha->id)->exists());

        // 3. Activar un cargo compatible (HU-019B)
        $cargoId = DB::table('th_cargo_programas as cp')->join('th_cargos as c', 'c.id', '=', 'cp.cargo_id')
            ->where('cp.program_id', $ficha->program_id)->where('c.estado', 'activo')->whereNull('c.deleted_at')->whereNotNull('c.area_id')
            ->value('c.id');

        $this->get("/talento-humano/fases/{$fase->id}/cargos")->assertOk();
        $this->put("/talento-humano/fases/{$fase->id}/cargos", ['cargos' => [$cargoId => ['activo' => 1, 'numero' => 2]]])
            ->assertRedirect()->assertSessionHasNoErrors();
        $activado = DB::table('th_cargos_activados')->where('fase_id', $fase->id)->where('cargo_id', $cargoId)->first();
        $this->assertNotNull($activado, 'El cargo no quedó activado');
        $this->assertSame(2, (int) $activado->numero_aprendices);

        // 4. Cronograma en borrador (HU-020A)
        $etapas = $this->fechasCronograma();
        $this->get("/talento-humano/fases/{$fase->id}/cronograma")->assertOk();
        $this->put("/talento-humano/fases/{$fase->id}/cronograma", ['etapas' => $etapas, 'accion' => 'borrador'])
            ->assertRedirect()->assertSessionHasNoErrors();
        $cronograma = DB::table('th_cronogramas')->where('fase_id', $fase->id)->latest('id')->first();
        $this->assertSame('borrador', $cronograma->estado);
        $this->assertSame(7, DB::table('th_cronograma_etapas')->where('cronograma_id', $cronograma->id)->count());

        // 5. Enviar a aprobación (HU-020B)
        $this->put("/talento-humano/fases/{$fase->id}/cronograma", ['etapas' => $etapas, 'accion' => 'enviar'])
            ->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame('enviado', DB::table('th_cronogramas')->where('id', $cronograma->id)->value('estado'));

        // Mientras está en aprobación no se modifica (HU-020B)
        $this->put("/talento-humano/fases/{$fase->id}/cronograma", ['etapas' => $etapas, 'accion' => 'borrador'])
            ->assertSessionHas('error');

        // 6. El Líder lo ve en aprobaciones y lo rechaza con motivo (HU-035B)
        $this->actingAs($lider)->get('/talento-humano/lider/aprobaciones')->assertOk();
        $this->get("/talento-humano/lider/aprobaciones/cronogramas/{$cronograma->id}")->assertOk();
        $this->patch("/talento-humano/lider/aprobaciones/cronogramas/{$cronograma->id}/rechazar", ['motivo' => 'Ajustar las fechas de entrevistas'])
            ->assertRedirect()->assertSessionHas('warning');
        $rechazado = DB::table('th_cronogramas')->where('id', $cronograma->id)->first();
        $this->assertSame('rechazado', $rechazado->estado);
        $this->assertSame('Ajustar las fechas de entrevistas', $rechazado->motivo_rechazo);

        // 7. El Gestor corrige y reenvía
        $this->actingAs($gestor)->put("/talento-humano/fases/{$fase->id}/cronograma", ['etapas' => $etapas, 'accion' => 'enviar'])
            ->assertSessionHasNoErrors();
        $this->assertSame('enviado', DB::table('th_cronogramas')->where('id', $cronograma->id)->value('estado'));

        // Sin cronograma aprobado no se puede publicar la convocatoria (HU-021)
        $this->put("/talento-humano/fases/{$fase->id}/convocatoria", [
            'titulo' => 'Convocatoria QA', 'umbral' => 60, 'politica_sin_aptos' => 'mayor_puntaje', 'accion' => 'publicar',
            'cargos' => [$activado->id => ['requisitos' => 'Liderazgo y trabajo en equipo']],
        ])->assertSessionHasErrors('convocatoria');
        $this->assertFalse(DB::table('th_convocatorias')->where('fase_id', $fase->id)->where('estado', 'publicada')->exists());

        // 8. El Líder lo aprueba (HU-035A)
        $this->actingAs($lider)->patch("/talento-humano/lider/aprobaciones/cronogramas/{$cronograma->id}/aprobar")
            ->assertRedirect()->assertSessionHas('success');
        $aprobado = DB::table('th_cronogramas')->where('id', $cronograma->id)->first();
        $this->assertSame('aprobado', $aprobado->estado);
        $this->assertEquals($lider->person_id, $aprobado->aprobado_por);
        $this->assertNotNull($aprobado->fecha_aprobacion);

        // Aprobar dos veces no cambia nada
        $this->patch("/talento-humano/lider/aprobaciones/cronogramas/{$cronograma->id}/aprobar")->assertSessionHas('error');

        // 9. Publicar la convocatoria (HU-022A, HU-022B)
        $this->actingAs($gestor)->get("/talento-humano/fases/{$fase->id}/convocatoria")->assertOk();
        $this->put("/talento-humano/fases/{$fase->id}/convocatoria", [
            'titulo' => 'Convocatoria QA', 'umbral' => 60, 'politica_sin_aptos' => 'mayor_puntaje', 'accion' => 'publicar',
            'cargos' => [$activado->id => ['requisitos' => 'Liderazgo y trabajo en equipo', 'documentos' => ['hoja_vida']]],
        ])->assertRedirect("/talento-humano/fases/{$fase->id}/convocatoria")->assertSessionHasNoErrors();

        $convocatoria = DB::table('th_convocatorias')->where('fase_id', $fase->id)->first();
        $this->assertSame('publicada', $convocatoria->estado);
        $this->assertSame($etapas['convocatoria']['inicio'], substr($convocatoria->fecha_apertura, 0, 10), 'HU-022 esc. 4: las fechas salen del cronograma');
        $this->assertSame($etapas['convocatoria']['fin'], substr($convocatoria->fecha_cierre, 0, 10));
        $this->assertSame('seleccion', DB::table('th_fases')->where('id', $fase->id)->value('estado'), 'Al publicar, la fase pasa a selección');
        $this->assertTrue(DB::table('th_convocatoria_cargos')->where('convocatoria_id', $convocatoria->id)->where('cargo_activado_id', $activado->id)->exists());

        // Publicada: ya no se cambian fichas, cargos ni la convocatoria (HU-017 esc. 7, HU-019)
        $this->put("/talento-humano/fases/{$fase->id}/fichas", ['fichas' => [$ficha->id, 999999]])->assertSessionHas('error');
        $this->put("/talento-humano/fases/{$fase->id}/cargos", ['cargos' => [$cargoId => ['activo' => 1, 'numero' => 3]]])->assertSessionHas('error');
        $this->put("/talento-humano/fases/{$fase->id}/convocatoria", ['titulo' => 'Otro', 'accion' => 'guardar'])->assertSessionHas('error');

        // 10. Con datos del proceso la fase ya no se elimina (HU-011B)
        $this->delete("/talento-humano/fases/{$fase->id}")->assertSessionHas('error');
        $this->assertTrue(DB::table('th_fases')->where('id', $fase->id)->exists());

        // 11. Un aprendiz de la ficha habilitada ve la convocatoria y el cronograma (HU-043, HU-044)
        $personaAprendiz = DB::table('apprentices')->where('course_id', $ficha->id)->where('apprentice_status', 'EN FORMACIÓN')->value('person_id');
        if ($personaAprendiz) {
            $usuario = $this->usuarioAprendizDe($personaAprendiz);
            $nombreCargo = DB::table('th_cargos')->where('id', $cargoId)->value('nombre');
            $this->actingAs($usuario)->get('/talento-humano/aprendiz/convocatoria')->assertOk()
                ->assertDontSee('Tu ficha no participa en la convocatoria actual')
                ->assertDontSee('La convocatoria aún no ha sido publicada')
                ->assertSee($nombreCargo);
            $this->get('/talento-humano/aprendiz/cronograma')->assertOk();
            $this->get('/talento-humano/aprendiz/postularme')->assertOk();
        }
    }

    private function usuarioAprendizDe(int $personId)
    {
        $existente = \App\Models\User::where('person_id', $personId)->first();
        if ($existente) {
            if (!$existente->roles->contains('slug', 'talentohumano.aprendiz')) {
                DB::table('role_user')->insert(['role_id' => DB::table('roles')->where('slug', 'talentohumano.aprendiz')->value('id'), 'user_id' => $existente->id]);
            }

            return $existente->fresh();
        }

        $user = \App\Models\User::forceCreate(['nickname' => "qa.ap.{$personId}", 'person_id' => $personId, 'email' => "qa.ap.{$personId}@folium.test", 'password' => bcrypt('x')]);
        DB::table('role_user')->insert(['role_id' => DB::table('roles')->where('slug', 'talentohumano.aprendiz')->value('id'), 'user_id' => $user->id]);

        return $user->fresh();
    }
}
