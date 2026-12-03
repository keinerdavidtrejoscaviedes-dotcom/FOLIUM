<?php

namespace Modules\TalentoHumano\Tests\Feature\Verificacion;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Modules\TalentoHumano\Tests\TalentoHumanoTestCase;

/**
 * HU-009A/B (RN-031): al suspender o reactivar una asignación, el otro responsable recibe aviso por correo.
 * Actúa el Administrador puro => avisa al Instructor Líder; actúa el Líder => avisa a los administradores.
 */
class VerificacionHu009Test extends TalentoHumanoTestCase
{
    private function asignacionVigente(): int
    {
        $fase = $this->crearFase(['estado' => 'en_curso']);

        return DB::table('th_asignaciones')->insertGetId([
            'person_id' => $this->actor('aprendiz')->person_id, 'cargo_id' => $this->cargoActivo()->id, 'fase_id' => $fase->id,
            'estado' => 'vigente', 'origen' => 'carga_inicial', 'fecha_inicio' => today(), 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function correos(): array
    {
        return collect(app('mail.manager')->mailer()->getSymfonyTransport()->messages())->map(fn ($m) => [
            'asunto' => $m->getOriginalMessage()->getSubject(),
            'para' => collect([...$m->getOriginalMessage()->getTo(), ...$m->getOriginalMessage()->getBcc()])->map(fn ($a) => $a->getAddress())->all(),
        ])->all();
    }

    public function test_administrador_suspende_y_reactiva_avisa_al_lider(): void
    {
        config(['mail.default' => 'array']);
        Mail::clearResolvedInstance('mail.manager');
        app()->forgetInstance('mail.manager');

        $this->soloLiderDePrueba();
        $lider = $this->actor('lider');
        $id = $this->asignacionVigente();

        $this->comoActor('admin')->patch("/talento-humano/lider/asignaciones/{$id}/suspender", ['justificacion' => 'Incumplimiento'])->assertSessionHasNoErrors();
        $this->assertSame('suspendida', DB::table('th_asignaciones')->where('id', $id)->value('estado'));
        $enviados = $this->correos();
        $this->assertCount(1, $enviados, 'Suspender: un correo');
        $this->assertSame('FOLIUM: se suspendió una asignación de cargo', $enviados[0]['asunto']);
        $this->assertContains($lider->email, $enviados[0]['para'], 'Suspender: avisa al Instructor Líder');

        $this->patch("/talento-humano/lider/asignaciones/{$id}/reactivar", ['justificacion' => 'Superado'])->assertSessionHasNoErrors();
        $this->assertSame('vigente', DB::table('th_asignaciones')->where('id', $id)->value('estado'));
        $enviados = $this->correos();
        $this->assertCount(2, $enviados, 'Reactivar: segundo correo');
        $this->assertSame('FOLIUM: se reactivó una asignación de cargo', $enviados[1]['asunto']);
        $this->assertContains($lider->email, $enviados[1]['para']);
    }
}
