<?php

namespace Modules\TalentoHumano\Tests\Feature\Verificacion;

use Illuminate\Support\Facades\DB;
use Modules\TalentoHumano\Tests\TalentoHumanoTestCase;

/** HU-015 escenario 2: historial de fases anteriores, solo consulta. */
class VerificacionHu015Test extends TalentoHumanoTestCase
{
    public function test_historial_de_fase_anterior(): void
    {
        $anterior = $this->crearFase(['estado' => 'cerrada', 'numero' => 9001]);
        $actual = $this->crearFase(['estado' => 'en_curso', 'numero' => 9002]);
        $id = DB::table('th_asignaciones')->insertGetId([
            'person_id' => $this->actor('aprendiz')->person_id, 'cargo_id' => $this->cargoActivo()->id, 'fase_id' => $anterior->id,
            'estado' => 'finalizada', 'origen' => 'acta', 'fecha_inicio' => today()->subMonths(6), 'fecha_fin' => today()->subMonth(), 'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->comoActor('admin');
        $this->get("/talento-humano/lider/asignaciones?fase={$anterior->id}")->assertOk()->assertSee('Finalizada');
        $detalle = $this->get("/talento-humano/lider/asignaciones/{$id}")->assertOk();
        $this->assertStringNotContainsString('Eliminar', $detalle->getContent(), 'HU-015 e3: no se ofrece eliminar');
        $this->assertStringNotContainsString('Suspender la asignación', $detalle->getContent(), 'Finalizada: solo consulta');
        $this->patch("/talento-humano/lider/asignaciones/{$id}/suspender", ['justificacion' => 'x']);
        $this->assertSame('finalizada', DB::table('th_asignaciones')->where('id', $id)->value('estado'));
        $this->get("/talento-humano/lider/asignaciones?fase={$actual->id}")->assertOk()->assertSee('No hay asignaciones registradas en esta fase');
    }
}
