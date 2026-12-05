<?php

namespace Modules\TalentoHumano\Tests\Feature\Recorrido;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Modules\TalentoHumano\Entities\Asignacion;
use Modules\TalentoHumano\Entities\Cargo;
use Modules\TalentoHumano\Entities\Fase;
use Modules\TalentoHumano\Services\FaseService;
use Modules\TalentoHumano\Support\AccesoTH;
use Modules\TalentoHumano\Support\GestionAsignaciones;
use Modules\TalentoHumano\Tests\TalentoHumanoTestCase;

/**
 * El cargo «Gestor de Talento Humano» lo ocupan 2 aprendices a la vez; mientras su asignación esté vigente reciben el rol
 * Gestor de TH y trabajan la fase entre los dos (RN-067, HU-012, HU-030). Se prueba el rol, el reparto del trabajo entre
 * ambos, la trazabilidad de quién hizo cada paso y la pérdida del rol al suspender o dejar de estar vigente.
 */
class DosGestoresTHTest extends TalentoHumanoTestCase
{
    private const ROL = 'talentohumano.gestor';

    private function tieneRol(User $u): bool
    {
        return $u->fresh()->roles->contains('slug', self::ROL);
    }

    private function aprendiz(): User
    {
        return $this->crearUsuario(['talentohumano.aprendiz']);
    }

    public function test_los_dos_gestores_de_th_reciben_el_rol_y_trabajan_la_fase(): void
    {
        $g1 = $this->aprendiz();
        $g2 = $this->aprendiz();
        $g3 = $this->aprendiz(); // asignado al cargo pero aún no vigente
        $cargo = Cargo::where('nombre', Asignacion::CARGO_GESTOR_TH)->firstOrFail();
        $max = (int) DB::table('th_fases')->max('numero');
        $faseActual = $this->crearFase(['numero' => $max + 400, 'estado' => 'en_curso', 'fecha_inicio' => today()->subDays(60)->toDateString(), 'fecha_fin' => today()->toDateString()]);

        // 1. Antes de la asignación no tienen el rol ni acceso a las acciones del Gestor
        foreach ([$g1, $g2] as $u) {
            $this->assertFalse($this->tieneRol($u));
            $this->actingAs($u)->post('/talento-humano/fases', ['numero' => $max + 1, 'fecha_inicio' => today()->addDay()->toDateString(), 'fecha_fin' => today()->addDays(100)->toDateString()])->assertForbidden();
        }

        // 2. Dos asignaciones vigentes al cargo → los dos reciben el rol; la «asignada» todavía no
        $a1 = GestionAsignaciones::crearCargaInicial($g1->person_id, $cargo, $faseActual, today()->subDays(30)->toDateString(), 'Carga inicial de prueba');
        $a2 = GestionAsignaciones::crearCargaInicial($g2->person_id, $cargo, $faseActual, today()->subDays(30)->toDateString(), 'Carga inicial de prueba');
        $a3 = Asignacion::create(['person_id' => $g3->person_id, 'cargo_id' => $cargo->id, 'fase_id' => $faseActual->id, 'estado' => 'asignada', 'origen' => 'acta']);
        GestionAsignaciones::sincronizarRolGestor($a3);
        $this->assertTrue($this->tieneRol($g1));
        $this->assertTrue($this->tieneRol($g2));
        $this->assertFalse($this->tieneRol($g3), 'una asignación solo «asignada» no da el rol (RN-067)');
        $this->assertSame(2, DB::table('audits')->where('event', 'rol_gestor_otorgado')->whereIn('auditable_id', [$a1->id, $a2->id])->count());

        foreach ([$g1, $g2] as $u) {
            $u = $u->fresh();
            $this->assertContains('gestor', AccesoTH::funciones($u));
            $this->assertTrue(AccesoTH::puedeModificar($u, 'programacion'));
            $this->assertTrue(AccesoTH::puedeModificar($u, 'activacion'));
            $this->assertSame('gestor', AccesoTH::rolMenuLateral($u));
            $this->actingAs($u)->get('/talento-humano/panel')->assertOk();
        }

        // 3. Límites del rol: ni el Gestor ni el aprendiz sin asignación aprueban cronogramas ni validan la selección
        foreach ([$g1, $g2] as $u) {
            $this->actingAs($u->fresh())->get('/talento-humano/lider/aprobaciones')->assertForbidden();
            $this->get('/talento-humano/seleccion')->assertForbidden();
        }
        $this->actingAs($g3->fresh())->post('/talento-humano/fases', ['numero' => $max + 2])->assertForbidden();

        // 4. Los dos gestores preparan la fase entre ambos
        $numero = $max + 500;
        $this->actingAs($g1->fresh())->post('/talento-humano/fases', ['numero' => $numero, 'fecha_inicio' => today()->addDay()->toDateString(), 'fecha_fin' => today()->addDays(200)->toDateString()])
            ->assertSessionHasNoErrors();
        $fase = Fase::where('numero', $numero)->firstOrFail();
        $this->assertSame((int) $g1->id, (int) DB::table('audits')->where('event', 'fase_registrada')->where('auditable_id', $fase->id)->value('user_id'), 'queda registrado que la fase la creó el Gestor 1');

        $ficha = app(FaseService::class)->fichasDisponibles()
            ->first(fn ($f) => !$f->sin_programa && !$f->sin_trimestre && ($f->aprendices ?? 0) > 0
                && DB::table('th_cargo_programas as cp')->join('th_cargos as c', 'c.id', '=', 'cp.cargo_id')
                    ->where('cp.program_id', $f->program_id)->where('c.estado', 'activo')->whereNull('c.deleted_at')->whereNotNull('c.area_id')->exists());
        $this->assertNotNull($ficha);

        $this->actingAs($g2->fresh())->put("/talento-humano/fases/{$fase->id}/fichas", ['fichas' => [$ficha->id]])->assertSessionHasNoErrors();
        $this->assertTrue(DB::table('th_fase_fichas')->where('fase_id', $fase->id)->where('course_id', $ficha->id)->exists(), 'el Gestor 2 sigue el trabajo del Gestor 1');

        $cargoId = DB::table('th_cargo_programas as cp')->join('th_cargos as c', 'c.id', '=', 'cp.cargo_id')
            ->where('cp.program_id', $ficha->program_id)->where('c.estado', 'activo')->whereNull('c.deleted_at')->whereNotNull('c.area_id')->value('c.id');
        $this->actingAs($g1->fresh())->put("/talento-humano/fases/{$fase->id}/cargos", ['cargos' => [$cargoId => ['activo' => 1, 'numero' => 2]]])->assertSessionHasNoErrors();
        $activado = DB::table('th_cargos_activados')->where('fase_id', $fase->id)->where('cargo_id', $cargoId)->first();
        $this->assertNotNull($activado);
        // El Gestor 2 ve lo que activó el Gestor 1 y lo puede ajustar mientras la fase no avance
        $this->actingAs($g2->fresh())->get("/talento-humano/fases/{$fase->id}/cargos")->assertOk();
        $this->put("/talento-humano/fases/{$fase->id}/cargos", ['cargos' => [$cargoId => ['activo' => 1, 'numero' => 3]]])->assertSessionHasNoErrors();
        $this->assertSame(3, (int) DB::table('th_cargos_activados')->where('id', $activado->id)->value('numero_aprendices'));

        // Cronograma: lo propone el Gestor 2 y queda a su nombre
        $etapas = $this->fechasCronograma();
        $this->put("/talento-humano/fases/{$fase->id}/cronograma", ['etapas' => $etapas, 'accion' => 'enviar'])->assertSessionHasNoErrors();
        $cronograma = DB::table('th_cronogramas')->where('fase_id', $fase->id)->latest('id')->first();
        $this->assertSame('enviado', $cronograma->estado);
        $this->assertSame((int) $g2->person_id, (int) $cronograma->enviado_por);

        // El Líder aprueba; el Gestor 1 publica la convocatoria
        $this->actingAs($this->actor('lider'))->patch("/talento-humano/lider/aprobaciones/cronogramas/{$cronograma->id}/aprobar")->assertSessionHas('success');
        $this->actingAs($g1->fresh())->put("/talento-humano/fases/{$fase->id}/convocatoria", [
            'titulo' => 'Convocatoria dos gestores', 'umbral' => 60, 'politica_sin_aptos' => 'mayor_puntaje', 'accion' => 'publicar',
            'cargos' => [$activado->id => ['requisitos' => 'Liderazgo', 'documentos' => ['hoja_vida']]],
        ])->assertSessionHasNoErrors();
        $this->assertSame('publicada', DB::table('th_convocatorias')->where('fase_id', $fase->id)->value('estado'));

        // Con la convocatoria publicada, ninguno de los dos cambia ya cargos ni fichas
        foreach ([$g1, $g2] as $u) {
            $this->actingAs($u->fresh())->put("/talento-humano/fases/{$fase->id}/cargos", ['cargos' => [$cargoId => ['activo' => 1, 'numero' => 4]]])->assertSessionHas('error');
        }

        // 5. El Administrador suspende al Gestor 1: pierde el rol y el acceso; el Gestor 2 sigue trabajando
        $this->actingAs($this->actor('admin'))->patch("/talento-humano/lider/asignaciones/{$a1->id}/suspender", ['justificacion' => 'Incumplió sus funciones en la fase'])->assertSessionHasNoErrors();
        $this->assertSame('suspendida', DB::table('th_asignaciones')->where('id', $a1->id)->value('estado'));
        $this->assertFalse($this->tieneRol($g1), 'suspendido pierde el rol');
        $this->assertTrue($this->tieneRol($g2));
        $this->actingAs($g1->fresh())->get("/talento-humano/fases/{$fase->id}/cargos")->assertForbidden();
        $this->actingAs($g2->fresh())->get("/talento-humano/fases/{$fase->id}/cargos")->assertOk();
        $this->assertTrue(DB::table('audits')->where('event', 'rol_gestor_retirado')->where('auditable_id', $a1->id)->exists());

        // 6. Reactivado, recupera el rol
        $this->actingAs($this->actor('admin'))->patch("/talento-humano/lider/asignaciones/{$a1->id}/reactivar", ['justificacion' => 'Se subsanó la situación'])->assertSessionHasNoErrors();
        $this->assertSame('vigente', DB::table('th_asignaciones')->where('id', $a1->id)->value('estado'));
        $this->assertTrue($this->tieneRol($g1));
        $this->actingAs($g1->fresh())->get("/talento-humano/fases/{$fase->id}/cargos")->assertOk();

        // 7. Al terminar la fase (asignación finalizada) los dos pierden el rol; solo se conserva el de quien siga vigente
        $a1->update(['estado' => 'finalizada', 'fecha_fin' => today()]);
        GestionAsignaciones::sincronizarRolGestor($a1->fresh());
        $this->assertFalse($this->tieneRol($g1));
        $this->assertTrue($this->tieneRol($g2), 'el otro Gestor conserva el rol mientras su asignación siga vigente');
        $a2->update(['estado' => 'finalizada', 'fecha_fin' => today()]);
        GestionAsignaciones::sincronizarRolGestor($a2->fresh());
        $this->assertFalse($this->tieneRol($g2));
        $this->actingAs($g2->fresh())->get("/talento-humano/fases/{$fase->id}/cargos")->assertForbidden();
    }
}
