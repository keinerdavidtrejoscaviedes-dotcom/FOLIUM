<?php

namespace Modules\TalentoHumano\Tests\Feature\Recorrido;

use Illuminate\Support\Facades\DB;
use Modules\TalentoHumano\Entities\Fase;
use Modules\TalentoHumano\Support\PreparacionEmpalmes;
use Modules\TalentoHumano\Tests\TalentoHumanoTestCase;

/**
 * Empalmes cuando la fase entrante tiene cargos vacantes (activados, sin aprendiz entrante) (HU-029A, HU-031B, RN-056 a RN-060).
 *
 * Fase saliente (vigentes): Gestor Pecuario (25), Líder de herramientas (50), Líder de riego (49) y Líder SST (12).
 * Fase entrante, cargos activados: Gerente de Producción (24, con entrante), Gestor Pecuario (25, VACANTE), Gestor Agrícola (38, con entrante),
 * Líder de herramientas (50, con entrante) y Líder de registros (53, VACANTE sin saliente).
 */
class EmpalmeConVacantesTest extends TalentoHumanoTestCase
{
    private Fase $saliente;
    private Fase $entrante;
    /** @var array<int,int> cargo_id => asignación saliente */
    private array $sal = [];
    /** @var array<int,int> cargo_id => asignación entrante */
    private array $ent = [];

    /** @var array<int,\App\Models\User> asignación => usuario aprendiz */
    private array $usr = [];

    private function asignacion(int $fase, int $cargo, string $estado, string $origen = 'acta'): int
    {
        $usuario = $this->crearUsuario(['talentohumano.aprendiz']);
        $id = DB::table('th_asignaciones')->insertGetId([
            'person_id' => $usuario->person_id, 'cargo_id' => $cargo, 'fase_id' => $fase, 'estado' => $estado,
            'origen' => $origen, 'fecha_inicio' => today()->subDays(100), 'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->usr[$id] = $usuario;

        return $id;
    }

    private function portalDe(int $asignacion): ?int
    {
        return (new \Modules\TalentoHumano\Support\PortalAprendiz($this->usr[$asignacion]->fresh()))->empalme?->id;
    }

    /**
     * Un empalme completo: inventario → verificación o validación → visita → firmas de aprendices e instructores → satisfacción → visto bueno.
     */
    private function firmaCompleta(int $cargo, ?int $salAsig, int $recAsig, int $jefeAsig): void
    {
        $f = $this->entrante->id;
        $e = $this->empalme($cargo);
        $sal = $salAsig ? $this->usr[$salAsig] : null;
        $rec = $this->usr[$recAsig];
        $jefe = $this->usr[$jefeAsig];
        $partic = array_values(array_filter([$sal, $rec]));
        $acta = fn () => DB::table('th_actas')->where('empalme_id', $e->id);

        $this->assertSame((int) $e->id, $this->portalDe($recAsig), "cargo {$cargo}: el portal del receptor muestra este empalme");
        if ($sal) {
            $this->assertSame((int) $e->id, $this->portalDe($salAsig), "cargo {$cargo}: el portal del saliente muestra este empalme");
        }

        // Inventario: lo registra el saliente (o el entrante si el cargo no tiene saliente)
        $this->actingAs($sal ?? $rec)->post('/talento-humano/aprendiz/empalme/inventario', ['items' => [
            ['item' => 'Machete', 'cantidad' => 4, 'estado' => 'Bueno', 'observacion' => ''],
            ['item' => 'Bomba de espalda', 'cantidad' => 2, 'estado' => 'Regular', 'observacion' => 'Una pierde presión'],
        ]]);
        $items = DB::table('th_inventario_empalme')->where('empalme_id', $e->id)->pluck('id')->all();
        $this->assertCount(2, $items, "cargo {$cargo}: inventario registrado");

        // Sin verificar o validar, la visita y la firma se bloquean
        $this->actingAs($partic[0])->post('/talento-humano/aprendiz/empalme/visita', ['fecha_visita' => today()->toDateString(), 'participantes' => ['Gestor']]);
        $this->assertEquals(0, DB::table('th_empalmes')->where('id', $e->id)->value('visita_confirmada'), "cargo {$cargo}: visita bloqueada sin verificación");

        if ($sal) {
            $this->actingAs($rec)->post('/talento-humano/aprendiz/empalme/verificacion', ['verificacion' => [$items[0] => ['coincide' => 1], $items[1] => ['coincide' => 1]]]);
            $this->assertSame(2, DB::table('th_inventario_empalme')->where('empalme_id', $e->id)->where('verificado', 1)->count(), "cargo {$cargo}: el entrante verifica");
        } else {
            $this->actingAs($this->actor('gestor'))->post("/talento-humano/fases/{$f}/empalmes/{$e->id}/inventario/validar");
            $this->assertNotEmpty(json_decode($acta()->value('contenido'), true)['inventario_validado'] ?? null, "cargo {$cargo}: el Gestor valida el inventario inicial");
        }

        // Visita
        $this->actingAs($partic[0])->post('/talento-humano/aprendiz/empalme/visita', ['fecha_visita' => today()->toDateString(), 'participantes' => ['Gestor de TH', 'Instructor del área']]);
        $this->assertEquals(1, DB::table('th_empalmes')->where('id', $e->id)->value('visita_confirmada'), "cargo {$cargo}: visita confirmada");

        // Firmas de los aprendices
        foreach ($partic as $u) {
            $this->actingAs($u)->post('/talento-humano/aprendiz/empalme/firmar');
        }
        $this->assertSame(count($partic), DB::table('th_firmas')->where('acta_id', $acta()->value('id'))->whereIn('person_id', collect($partic)->pluck('person_id'))->count(), "cargo {$cargo}: firman todos los aprendices");

        // Instructor del área y jefe inmediato, cada uno desde su cuenta
        $tecnico = $this->actor('tecnico');
        $this->actingAs($this->actor('gestor'))->post("/talento-humano/fases/{$f}/empalmes/{$e->id}/firmantes", ['instructor_area_id' => $tecnico->person_id, 'jefe_inmediato_id' => $jefe->person_id]);
        $this->assertSame((int) $jefe->person_id, (int) DB::table('th_empalmes')->where('id', $e->id)->value('jefe_inmediato_id'), "cargo {$cargo}: firmantes designados");
        $this->actingAs($tecnico)->post("/talento-humano/actas-por-firmar/{$e->id}/firmar");
        // La plantilla del área decide si el jefe inmediato también firma; si lo exige, el acta aún no está firmada
        if (in_array('jefe_inmediato', \Modules\TalentoHumano\Support\ActaRecibimiento::firmantes(\Modules\TalentoHumano\Entities\Empalme::with(['acta', 'cargo'])->find($e->id)), true)) {
            $this->assertNotSame('firmada', $acta()->value('estado'), "cargo {$cargo}: falta el jefe inmediato");
        }
        $this->actingAs($jefe)->post("/talento-humano/actas-por-firmar/{$e->id}/firmar");
        $this->assertSame('firmada', $acta()->value('estado'), "cargo {$cargo}: acta firmada por todas las partes");

        // Visto bueno sin satisfacción: bloqueado
        $this->actingAs($this->actor('gestor'))->post("/talento-humano/empalmes/{$e->id}/visto-bueno");
        $this->assertNotSame('cerrado', DB::table('th_empalmes')->where('id', $e->id)->value('estado'), "cargo {$cargo}: sin satisfacción no hay visto bueno");

        foreach ($partic as $u) {
            $this->actingAs($u)->post('/talento-humano/aprendiz/satisfaccion/enviar', ['respuestas' => [0 => 5, 1 => 4, 2 => 4, 3 => 3, 4 => 5], 'comentario' => 'Buen empalme']);
        }
        $this->assertSame(count($partic), DB::table('th_satisfaccion_empalme')->where('empalme_id', $e->id)->count(), "cargo {$cargo}: satisfacción de todos");

        // Visto bueno: solo el Gestor
        $this->actingAs($this->actor('instructorTh'))->post("/talento-humano/empalmes/{$e->id}/visto-bueno")->assertForbidden();
        $this->assertNotSame('cerrado', DB::table('th_empalmes')->where('id', $e->id)->value('estado'));
        $this->actingAs($this->actor('gestor'))->post("/talento-humano/empalmes/{$e->id}/visto-bueno");
        $this->assertSame('cerrado', DB::table('th_empalmes')->where('id', $e->id)->value('estado'), "cargo {$cargo}: empalme cerrado con visto bueno");
        $this->assertSame('vigente', DB::table('th_asignaciones')->where('id', $recAsig)->value('estado'), "cargo {$cargo}: quien recibe queda vigente");
    }

    private function escenario(): void
    {
        $max = (int) DB::table('th_fases')->max('numero');
        $this->saliente = $this->crearFase(['numero' => $max + 899, 'estado' => 'en_curso', 'fecha_inicio' => today()->subDays(120)->toDateString(), 'fecha_fin' => today()->subDay()->toDateString()]);
        $this->entrante = $this->crearFase(['numero' => $max + 900, 'estado' => 'empalme']);
        $gestor = $this->actor('gestor');

        foreach ([25, 50, 49, 12] as $cargo) {
            $this->sal[$cargo] = $this->asignacion($this->saliente->id, $cargo, 'vigente');
        }
        foreach ([24, 25, 38, 50, 53] as $cargo) {
            DB::table('th_cargos_activados')->insert([
                'fase_id' => $this->entrante->id, 'cargo_id' => $cargo, 'numero_aprendices' => 1, 'activado_por' => $gestor->person_id,
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }
        foreach ([24, 38, 50] as $cargo) { // 25 y 53 quedan sin entrante: vacantes
            $this->ent[$cargo] = $this->asignacion($this->entrante->id, $cargo, 'asignada');
        }
        // Acta de seleccionados publicada: requisito para preparar empalmes
        DB::table('th_actas')->insert([
            'tipo' => 'seleccionados', 'fase_id' => $this->entrante->id, 'contenido' => json_encode(['filas' => [], 'vacantes' => ['Gestor Pecuario', 'Líder de registros']]),
            'estado' => 'publicada', 'publicada_por' => $gestor->person_id, 'fecha_publicacion' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function empalme(int $cargo): ?object
    {
        return DB::table('th_empalmes')->where('fase_id', $this->entrante->id)->where('cargo_id', $cargo)->first();
    }

    private function participantes(int $empalme, string $papel): array
    {
        return DB::table('th_empalme_participantes')->where('empalme_id', $empalme)->where('papel', $papel)->pluck('asignacion_id')->map(fn ($v) => (int) $v)->sort()->values()->all();
    }

    public function test_firma_completa_de_los_empalmes_con_cargos_vacantes(): void
    {
        $this->escenario();
        $f = $this->entrante->id;
        $this->comoActor('gestor')->post("/talento-humano/fases/{$f}/empalmes/preparar")->assertSessionHas('success');

        // El Gerente de Producción (24) y el Gestor Agrícola (38) están en dos empalmes cada uno: el de inventario inicial de su
        // cargo y el que reciben del saliente de un cargo vacante o no activado. El portal muestra primero el último creado.
        $e24 = (int) $this->empalme(24)->id;
        $e25 = (int) $this->empalme(25)->id;
        $e38 = (int) $this->empalme(38)->id;
        $e49 = (int) $this->empalme(49)->id;
        $this->assertSame($e24, $this->portalDe($this->ent[24]));
        $this->assertSame($e38, $this->portalDe($this->ent[38]));

        // Cargos con saliente y con entrante propio
        $this->firmaCompleta(50, $this->sal[50], $this->ent[50], $this->ent[38]);

        // Gerente de Producción: primero su inventario inicial; al cerrarlo, el portal pasa al empalme que recibe del Gestor Pecuario vacante
        $this->firmaCompleta(24, null, $this->ent[24], $this->ent[50]);
        $this->assertSame($e25, $this->portalDe($this->ent[24]), 'cerrado el primero, el portal muestra el siguiente empalme');
        $this->firmaCompleta(25, $this->sal[25], $this->ent[24], $this->ent[50]);

        // Gestor Agrícola: igual con el empalme que recibe del Líder de riego (cargo no activado)
        $this->firmaCompleta(38, null, $this->ent[38], $this->ent[50]);
        $this->assertSame($e49, $this->portalDe($this->ent[38]));
        $this->firmaCompleta(49, $this->sal[49], $this->ent[38], $this->ent[50]);

        $this->assertSame(5, DB::table('th_empalmes')->where('fase_id', $f)->where('estado', 'cerrado')->count());
        $this->assertSame(3, DB::table('th_asignaciones')->where('fase_id', $f)->where('estado', 'vigente')->count(), 'los 3 entrantes quedan vigentes');
        $this->assertSame(0, DB::table('th_asignaciones')->where('fase_id', $f)->whereIn('cargo_id', [25, 53])->count(), 'los cargos vacantes siguen sin aprendiz');

        // Cierre de la fase saliente: solo falta el Líder SST sin a quién entregar
        $this->actingAs($this->actor('gestor'))->post("/talento-humano/fases/{$f}/empalmes/cerrar-fase-saliente")->assertSessionHas('error');
        DB::table('th_asignaciones')->where('id', $this->sal[12])->update(['estado' => 'finalizada', 'fecha_fin' => today()]);
        $this->post("/talento-humano/fases/{$f}/empalmes/cerrar-fase-saliente")->assertSessionHas('success');
        $this->assertSame('cerrada', DB::table('th_fases')->where('id', $this->saliente->id)->value('estado'));
        $this->assertSame(4, DB::table('th_asignaciones')->where('fase_id', $this->saliente->id)->where('estado', 'finalizada')->count());
    }

    public function test_el_inventario_no_cambia_despues_de_la_visita_ni_de_las_firmas(): void
    {
        $this->escenario();
        $f = $this->entrante->id;
        $this->comoActor('gestor')->post("/talento-humano/fases/{$f}/empalmes/preparar");
        $e = (int) $this->empalme(50)->id;
        $sal = $this->usr[$this->sal[50]];
        $rec = $this->usr[$this->ent[50]];
        $gestor = $this->actor('gestor');
        $items = fn () => DB::table('th_inventario_empalme')->where('empalme_id', $e)->orderBy('id');
        $nuevo = ['item' => 'Pala', 'cantidad' => 1, 'estado' => 'Bueno'];
        $verificar = fn () => $this->actingAs($rec)->post('/talento-humano/aprendiz/empalme/verificacion', [
            'verificacion' => $items()->pluck('id')->mapWithKeys(fn ($id) => [$id => ['coincide' => 1]])->all(),
        ]);

        $this->actingAs($sal)->post('/talento-humano/aprendiz/empalme/inventario', ['items' => [['item' => 'Machete', 'cantidad' => 4, 'estado' => 'Bueno']]]);
        $verificar();

        // Antes de la visita se puede agregar, pero el ítem queda sin verificar: lo revisa quien recibe
        $this->actingAs($gestor)->post("/talento-humano/empalmes/{$e}/items", $nuevo)->assertSessionHas('success');
        $this->assertSame(0, (int) $items()->where('item', 'Pala')->value('verificado'));
        $this->actingAs($sal)->post('/talento-humano/aprendiz/empalme/visita', ['fecha_visita' => today()->toDateString(), 'participantes' => ['Gestor']]);
        $this->assertEquals(0, $this->empalme(50)->visita_confirmada, 'con un ítem sin verificar no hay visita');
        $verificar();
        $this->actingAs($sal)->post('/talento-humano/aprendiz/empalme/visita', ['fecha_visita' => today()->toDateString(), 'participantes' => ['Gestor']]);
        $this->assertEquals(1, $this->empalme(50)->visita_confirmada);

        $bloqueado = function (string $momento) use ($e, $items, $nuevo, $gestor, $sal, $rec) {
            $antes = $items()->get(['item', 'cantidad', 'estado', 'verificado', 'novedad'])->toJson();
            $this->actingAs($gestor)->post("/talento-humano/empalmes/{$e}/items", $nuevo)->assertSessionHas('error');
            $this->actingAs($gestor)->post("/talento-humano/empalmes/{$e}/item/{$items()->value('id')}/toggle")->assertSessionHas('error');
            $this->actingAs($gestor)->get("/talento-humano/empalmes/{$e}")->assertOk()->assertDontSee('Agregar elemento');
            $this->actingAs($rec)->post('/talento-humano/aprendiz/empalme/verificacion', ['verificacion' => [$items()->value('id') => ['novedad' => 'Cambio tardío']]]);
            $this->actingAs($sal)->post('/talento-humano/aprendiz/empalme/inventario', ['items' => [$nuevo]]);
            $this->actingAs($sal)->post('/talento-humano/aprendiz/empalme/visita', ['fecha_visita' => today()->toDateString(), 'participantes' => ['Otra persona']]);
            $this->assertSame($antes, $items()->get(['item', 'cantidad', 'estado', 'verificado', 'novedad'])->toJson(), "{$momento}: el inventario no cambia");
            $this->assertSame(['Gestor'], json_decode($this->empalme(50)->participantes_visita, true), "{$momento}: la visita no cambia");
        };

        $bloqueado('con la visita confirmada');
        $this->actingAs($sal)->post('/talento-humano/aprendiz/empalme/firmar');
        $this->actingAs($rec)->post('/talento-humano/aprendiz/empalme/firmar');
        $this->assertSame(2, DB::table('th_firmas')->whereIn('person_id', [$sal->person_id, $rec->person_id])->count());
        $bloqueado('con el acta firmada');

        DB::table('th_empalmes')->where('id', $e)->update(['estado' => 'cerrado']);
        $this->actingAs($gestor)->post("/talento-humano/empalmes/{$e}/items", $nuevo)->assertSessionHas('error');
        $this->assertSame(2, $items()->count(), 'con el empalme cerrado tampoco');
    }

    public function test_un_inventario_incompleto_no_falla_ni_borra_lo_registrado(): void
    {
        $this->escenario();
        $f = $this->entrante->id;
        $this->comoActor('gestor')->post("/talento-humano/fases/{$f}/empalmes/preparar");
        $e = $this->empalme(50);
        $sal = $this->usr[$this->sal[50]];
        $items = fn () => DB::table('th_inventario_empalme')->where('empalme_id', $e->id)->orderBy('id')->pluck('item')->all();
        DB::table('th_inventario_cargo')->where('cargo_id', 50)->delete();
        DB::table('th_plantillas_acta')->update(['items_base' => json_encode([])]);
        $incompleto = ['items' => [['item' => 'Sin cantidad', 'cantidad' => '', 'estado' => 'Bueno']]];

        // Sin inventario previo, la pantalla vuelve a mostrar el ítem incompleto (antes respondía error 500)
        $this->actingAs($sal)->get('/talento-humano/aprendiz/empalme')->assertOk();
        $this->assertSame([], $items());
        $this->from('/talento-humano/aprendiz/empalme')->followingRedirects()
            ->post('/talento-humano/aprendiz/empalme/inventario', $incompleto)->assertOk()->assertSee('Sin cantidad');
        $this->assertSame([], $items());
        $this->followingRedirects = false;

        // Con inventario registrado, un envío sin ningún ítem completo no lo borra, tampoco en el cargo
        $this->actingAs($sal)->post('/talento-humano/aprendiz/empalme/inventario', ['items' => [['item' => 'Machete', 'cantidad' => 4, 'estado' => 'Bueno']]]);
        foreach ([$incompleto, ['items' => []]] as $envio) {
            $this->actingAs($sal)->post('/talento-humano/aprendiz/empalme/inventario', $envio)->assertSessionHas('error');
            $this->assertSame(['Machete'], $items());
            $this->assertSame(['Machete'], DB::table('th_inventario_cargo')->where('cargo_id', 50)->pluck('item')->all());
        }
    }

    public function test_quien_participa_en_dos_empalmes_ve_y_trabaja_ambos(): void
    {
        $this->escenario();
        $f = $this->entrante->id;
        $this->comoActor('gestor')->post("/talento-humano/fases/{$f}/empalmes/preparar");
        $inicial = (int) $this->empalme(24)->id;   // su propio cargo, sin saliente
        $recibido = (int) $this->empalme(25)->id;  // el que recibe del cargo vacante
        $ajeno = (int) $this->empalme(50)->id;
        $usuario = $this->usr[$this->ent[24]];
        $items = fn (int $e) => DB::table('th_inventario_empalme')->where('empalme_id', $e)->where('item', 'Machete')->count();
        $envio = ['items' => [['item' => 'Machete', 'cantidad' => 1, 'estado' => 'Bueno']]];

        $this->actingAs($usuario)->get('/talento-humano/aprendiz/empalme')->assertOk()->assertSee('Tienes 2 empalmes');
        foreach ([$inicial, $recibido] as $e) {
            $this->actingAs($usuario)->get("/talento-humano/aprendiz/empalme?empalme={$e}")->assertOk()
                ->assertSee("/talento-humano/aprendiz/empalme?empalme={$e}", false);
        }
        $this->actingAs($usuario)->post("/talento-humano/aprendiz/empalme/inventario?empalme={$inicial}", $envio)->assertSessionHas('success');
        $this->assertSame([1, 0], [$items($inicial), $items($recibido)], 'se guarda en el empalme elegido');

        // El empalme de otras personas no se puede abrir ni cambiar
        $this->actingAs($usuario)->get("/talento-humano/aprendiz/empalme?empalme={$ajeno}")->assertOk()->assertSee('No tienes un empalme asignado');
        $this->actingAs($usuario)->post("/talento-humano/aprendiz/empalme/inventario?empalme={$ajeno}", $envio)->assertForbidden();
        $this->assertSame(0, $items($ajeno));
    }

    public function test_las_pantallas_del_gestor_muestran_las_firmas_y_las_fases_reales(): void
    {
        $this->escenario();
        $f = $this->entrante->id;
        $this->comoActor('gestor')->post("/talento-humano/fases/{$f}/empalmes/preparar");
        $this->firmaCompleta(50, $this->sal[50], $this->ent[50], $this->ent[38]);
        $e = $this->empalme(50);
        $firmas = DB::table('th_firmas')->whereIn('acta_id', DB::table('th_actas')->where('empalme_id', $e->id)->pluck('id'))->count();

        $this->actingAs($this->actor('gestor'))->get("/talento-humano/empalmes/{$e->id}")->assertOk()
            ->assertSee('Firmó digitalmente')->assertDontSee('Pendiente de firma')
            ->assertSee("Saliente (Fase {$this->saliente->numero})")->assertSee("Receptor (Fase {$this->entrante->numero})")
            ->assertDontSee('Fase 35');
        $this->actingAs($this->actor('gestor'))->get('/talento-humano/empalmes')->assertOk()
            ->assertSee("{$firmas}/{$firmas} firmas")->assertSee('Cerrado')
            ->assertSee("Saliente (Fase {$this->saliente->numero})")->assertDontSee('Fase 36');
    }

    public function test_el_visto_bueno_dice_quien_falta_y_registra_el_inicio_de_la_vinculacion(): void
    {
        $this->escenario();
        $f = $this->entrante->id;
        $this->comoActor('gestor')->post("/talento-humano/fases/{$f}/empalmes/preparar");
        DB::table('th_asignaciones')->where('id', $this->ent[50])->update(['fecha_inicio' => null]);
        $e = (int) $this->empalme(50)->id;
        $nombre = fn ($usuario) => trim($usuario->person->first_name . ' ' . $usuario->person->first_last_name);
        $sal = $this->usr[$this->sal[50]];
        $rec = $this->usr[$this->ent[50]];
        $mensaje = function () use ($e) {
            $this->actingAs($this->actor('gestor'))->post("/talento-humano/empalmes/{$e}/visto-bueno");

            return (string) session('error');
        };

        // Sin firmas: indica quiénes faltan (HU-030 esc. 2)
        $this->actingAs($rec)->get('/talento-humano/aprendiz/empalme');
        $this->assertStringContainsString($nombre($sal), $mensaje());
        $this->assertStringContainsString($nombre($rec), $mensaje());

        // Falta el formulario de uno solo: lo nombra (HU-030 esc. 3)
        $acta = DB::table('th_actas')->where('empalme_id', $e)->value('id');
        DB::table('th_actas')->where('id', $acta)->update(['estado' => 'firmada']);
        DB::table('th_satisfaccion_empalme')->insert(['empalme_id' => $e, 'person_id' => $sal->person_id, 'respuestas' => '{}', 'created_at' => now(), 'updated_at' => now()]);
        $this->assertStringContainsString('Falta: ' . $nombre($rec), $mensaje());
        $this->assertStringNotContainsString($nombre($sal), $mensaje());

        // Con todo completo, la vinculación queda con fecha de inicio
        DB::table('th_satisfaccion_empalme')->insert(['empalme_id' => $e, 'person_id' => $rec->person_id, 'respuestas' => '{}', 'created_at' => now(), 'updated_at' => now()]);
        $this->assertSame('', $mensaje());
        $this->assertSame(today()->toDateString(), substr((string) DB::table('th_asignaciones')->where('id', $this->ent[50])->value('fecha_inicio'), 0, 10));
        $this->actingAs($this->actor('gestor'))->get("/talento-humano/empalmes/{$e}")->assertSee('Visto bueno del Gestor de TH otorgado');
    }

    public function test_quien_ya_firmo_como_aprendiz_no_provoca_un_error_al_firmar_como_jefe(): void
    {
        $this->escenario();
        $f = $this->entrante->id;
        $this->comoActor('gestor')->post("/talento-humano/fases/{$f}/empalmes/preparar");
        $e = (int) $this->empalme(50)->id;
        DB::table('th_plantillas_acta')->insert([
            'area_id' => DB::table('th_cargos')->where('id', 50)->value('area_id'), 'nombre' => 'Plantilla con jefe inmediato',
            'secciones' => json_encode([]), 'columnas_inventario' => json_encode([]),
            'firmantes' => json_encode(['saliente', 'receptor', 'jefe_inmediato']), 'estado' => 'vigente',
        ]);
        // El aprendiz que recibe el cargo es a la vez el jefe inmediato designado
        $receptor = $this->usr[$this->ent[50]];
        DB::table('th_empalmes')->where('id', $e)->update(['jefe_inmediato_id' => $receptor->person_id]);
        $this->actingAs($receptor)->get('/talento-humano/aprendiz/empalme');
        $acta = \Modules\TalentoHumano\Support\ActaRecibimiento::asegurar(\Modules\TalentoHumano\Entities\Empalme::find($e));
        foreach ([$this->sal[50], $this->ent[50]] as $asignacion) {
            DB::table('th_firmas')->insert([
                'acta_id' => $acta->id, 'person_id' => DB::table('th_asignaciones')->where('id', $asignacion)->value('person_id'),
                'rol_firmante' => 'Aprendiz', 'fecha_firma' => now(), 'created_at' => now(), 'updated_at' => now(),
            ]);
        }

        $this->actingAs($receptor)->post("/talento-humano/actas-por-firmar/{$e}/firmar")
            ->assertRedirect()->assertSessionHas('error');
        $this->assertSame(2, DB::table('th_firmas')->where('acta_id', $acta->id)->count());
    }

    public function test_un_acta_ya_firmada_deja_de_contar_como_pendiente(): void
    {
        $this->escenario();
        $f = $this->entrante->id;
        $this->comoActor('gestor')->post("/talento-humano/fases/{$f}/empalmes/preparar");
        $e = (int) $this->empalme(50)->id;
        // La base de pruebas no tiene plantilla para el área del cargo: sin ella el acta solo pide saliente y receptor
        DB::table('th_plantillas_acta')->insert([
            'area_id' => DB::table('th_cargos')->where('id', 50)->value('area_id'), 'nombre' => 'Plantilla con instructor del área',
            'secciones' => json_encode([]), 'columnas_inventario' => json_encode([]),
            'firmantes' => json_encode(['saliente', 'receptor', 'instructor_area']), 'estado' => 'vigente',
        ]);
        $tecnico = $this->actor('tecnico');
        $this->actingAs($this->actor('gestor'))->post("/talento-humano/fases/{$f}/empalmes/{$e}/firmantes", ['instructor_area_id' => $tecnico->person_id]);
        $pendientes = fn () => \Modules\TalentoHumano\Support\ActaRecibimiento::sinMiFirma($tecnico->person_id)->pluck('id')->all();
        $this->assertContains($e, $pendientes());

        $this->actingAs($this->usr[$this->ent[50]])->get('/talento-humano/aprendiz/empalme');
        DB::table('th_firmas')->insert([
            'acta_id' => DB::table('th_actas')->where('empalme_id', $e)->value('id'), 'person_id' => $tecnico->person_id,
            'rol_firmante' => 'Instructor del área', 'fecha_firma' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->assertNotContains($e, $pendientes());
    }

    public function test_empalmes_con_cargos_vacantes(): void
    {
        $this->escenario();
        $f = $this->entrante->id;

        // Sin acta publicada no se prepara nada (se comprueba con otra fase sin acta)
        $otra = $this->crearFase(['numero' => (int) DB::table('th_fases')->max('numero') + 1]);
        $this->comoActor('gestor')->post("/talento-humano/fases/{$otra->id}/empalmes/preparar")->assertSessionHas('error');

        // 1. Preparar
        $this->post("/talento-humano/fases/{$f}/empalmes/preparar")->assertSessionHas('success')->assertSessionHas('warning');
        $this->assertSame(5, DB::table('th_empalmes')->where('fase_id', $f)->count(), '3 entregas + 2 inventarios iniciales');

        // El saliente del cargo vacante (Gestor Pecuario) entrega al jefe (Gerente de Producción) que sí tiene entrante
        $vacanteConSaliente = $this->empalme(25);
        $this->assertNotNull($vacanteConSaliente, 'el cargo vacante con saliente sí tiene empalme de salida');
        $this->assertSame(24, (int) $vacanteConSaliente->cargo_receptor_id);
        $this->assertSame([$this->sal[25]], $this->participantes($vacanteConSaliente->id, 'saliente'));
        $this->assertSame([$this->ent[24]], $this->participantes($vacanteConSaliente->id, 'receptor'));

        // Cargo vacante SIN saliente: no hay empalme (nadie que entregue ni reciba)
        $this->assertNull($this->empalme(53), 'un cargo vacante sin saliente no genera empalme');

        // Cargo no activado en la fase entrante: su saliente entrega al superior activado con entrante
        $riego = $this->empalme(49);
        $this->assertSame(38, (int) $riego->cargo_receptor_id);
        $this->assertSame([$this->sal[49]], $this->participantes($riego->id, 'saliente'));
        $this->assertSame([$this->ent[38]], $this->participantes($riego->id, 'receptor'));

        // Cargo activado con entrante y saliente: entrega normal
        $herr = $this->empalme(50);
        $this->assertSame(50, (int) $herr->cargo_receptor_id);
        $this->assertSame([$this->sal[50]], $this->participantes($herr->id, 'saliente'));
        $this->assertSame([$this->ent[50]], $this->participantes($herr->id, 'receptor'));

        // Cargos nuevos con entrante y sin saliente: inventario inicial (sin saliente), que valida el Gestor
        foreach ([24, 38] as $nuevo) {
            $e = $this->empalme($nuevo);
            $this->assertNotNull($e, "cargo {$nuevo} con entrante y sin saliente: empalme de inventario inicial");
            $this->assertSame([], $this->participantes($e->id, 'saliente'));
            $this->assertContains($this->ent[$nuevo], $this->participantes($e->id, 'receptor'));
        }

        // 2. Saliente sin ningún superior activado: no tiene a quién entregar y queda a la vista
        $this->assertNull($this->empalme(12));
        $sin = PreparacionEmpalmes::salientesSinEmpalme($this->entrante);
        $this->assertSame([$this->sal[12]], $sin->pluck('id')->map(fn ($v) => (int) $v)->all(), 'solo el Líder SST queda sin empalme');
        $this->get("/talento-humano/fases/{$f}/empalmes")->assertOk();

        // 3. Repetir no duplica
        $this->post("/talento-humano/fases/{$f}/empalmes/preparar")->assertSessionHas('info');
        $this->assertSame(5, DB::table('th_empalmes')->where('fase_id', $f)->count());

        // 4. Citaciones a los 5 empalmes
        $this->post("/talento-humano/fases/{$f}/empalmes/citar")->assertSessionHas('success');

        // 5. Cierre de la fase saliente con empalmes abiertos y un saliente sin empalme: bloqueado
        $this->post("/talento-humano/fases/{$f}/empalmes/cerrar-fase-saliente")->assertSessionHas('error');
        $this->assertSame('en_curso', DB::table('th_fases')->where('id', $this->saliente->id)->value('estado'));

        // Con los 3 empalmes de salida cerrados, sigue bloqueado por el saliente sin empalme
        DB::table('th_empalmes')->whereIn('id', [$vacanteConSaliente->id, $riego->id, $herr->id])->update(['estado' => 'cerrado']);
        $this->post("/talento-humano/fases/{$f}/empalmes/cerrar-fase-saliente")->assertSessionHas('error');
        $this->assertStringContainsString('Líder Subsistema SST', (string) session('error'), 'el aviso nombra el cargo pendiente');
        $this->assertSame('vigente', DB::table('th_asignaciones')->where('id', $this->sal[25])->value('estado'));

        // 6. Al resolverse el saliente huérfano (se finaliza su asignación) la fase saliente cierra
        DB::table('th_asignaciones')->where('id', $this->sal[12])->update(['estado' => 'finalizada', 'fecha_fin' => today()]);
        $this->post("/talento-humano/fases/{$f}/empalmes/cerrar-fase-saliente")->assertSessionHas('success');
        $this->assertSame('cerrada', DB::table('th_fases')->where('id', $this->saliente->id)->value('estado'));
        $this->assertSame('en_curso', DB::table('th_fases')->where('id', $f)->value('estado'));
        $this->assertSame(0, DB::table('th_asignaciones')->where('fase_id', $this->saliente->id)->whereIn('estado', ['vigente', 'suspendida'])->count());

        // Los cargos vacantes de la fase entrante nunca tuvieron asignación
        $this->assertSame(0, DB::table('th_asignaciones')->where('fase_id', $f)->whereIn('cargo_id', [25, 53])->count());
    }
}
