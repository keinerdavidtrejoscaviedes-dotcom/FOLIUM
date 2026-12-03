<?php

namespace Modules\TalentoHumano\Tests\Feature\Verificacion;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Modules\TalentoHumano\Tests\TalentoHumanoTestCase;

/**
 * HU-008: aviso al Administrador (correo y alerta en su panel) cuando faltan las condiciones mínimas para enviar el cronograma.
 */
class VerificacionHu008Test extends TalentoHumanoTestCase
{
    private function enviarCronograma(): \Illuminate\Testing\TestResponse
    {
        // Correo real al transporte «array» para poder contarlo (Mail::raw no se registra con Mail::fake)
        config(['mail.default' => 'array']);
        Mail::clearResolvedInstance('mail.manager');
        app()->forgetInstance('mail.manager');

        $fase = $this->crearFase(['estado' => 'planeacion']);
        DB::table('th_cargos_activados')->insert([
            'fase_id' => $fase->id, 'cargo_id' => $this->cargoActivo()->id, 'numero_aprendices' => 1,
            'activado_por' => $this->actor('gestor')->person_id, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->actor('admin'); // el Administrador de prueba, destinatario del aviso

        return $this->comoActor('gestor')->put("/talento-humano/fases/{$fase->id}/cronograma", ['etapas' => $this->fechasCronograma(), 'accion' => 'enviar']);
    }

    private function correosEnviados(): int
    {
        return count(app('mail.manager')->mailer()->getSymfonyTransport()->messages());
    }

    public function test_e1_sin_lider(): void
    {
        DB::table('th_designaciones')->where('tipo', 'lider_estrategia')->update(['fecha_retiro' => now()->subDay(), 'updated_at' => now()]);

        $r = $this->enviarCronograma();

        $r->assertSessionHasErrors('cronograma');
        $this->assertContains('No hay un Instructor Líder designado para aprobar el cronograma.', session('errors')->get('cronograma'));
        $this->assertSame(0, DB::table('th_cronogramas')->where('estado', 'enviado')->whereDate('created_at', today())->count(), 'No debe enviarse el cronograma');
        $this->assertTrue(DB::table('th_alertas')->where('created_at', '>=', today())->exists(), 'Debe quedar alerta para el panel del Administrador');
        $this->assertGreaterThan(0, $this->correosEnviados(), 'Debe avisarse al Administrador por correo');
    }

    public function test_e2_sin_psicologo(): void
    {
        $rolId = DB::table('roles')->where('slug', 'talentohumano.psicologo')->value('id');
        DB::table('role_user')->where('role_id', $rolId)->delete();

        $r = $this->enviarCronograma();

        $r->assertSessionHasErrors('cronograma');
        $this->assertContains('Debe existir al menos un psicólogo activo para iniciar el proceso de selección.', session('errors')->get('cronograma'));
        $this->assertTrue(DB::table('th_alertas')->where('created_at', '>=', today())->exists());
        $this->assertGreaterThan(0, $this->correosEnviados());
    }

    public function test_e3_condiciones_completas_no_avisa(): void
    {
        $antes = DB::table('th_alertas')->count();

        $r = $this->enviarCronograma();

        $r->assertSessionHasNoErrors();
        $this->assertSame($antes, DB::table('th_alertas')->count(), 'No debe crear alertas');
        // Solo sale el aviso de aprobación al Líder; ningún correo de «faltan condiciones» al Administrador
        $asuntos = collect(app('mail.manager')->mailer()->getSymfonyTransport()->messages())->map(fn ($m) => $m->getOriginalMessage()->getSubject());
        $this->assertCount(0, $asuntos->filter(fn ($a) => str_contains($a, 'faltan condiciones')), 'No debe avisar al Administrador: ' . $asuntos->implode(' | '));
    }
}
