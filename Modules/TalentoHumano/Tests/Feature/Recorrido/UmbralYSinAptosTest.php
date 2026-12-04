<?php

namespace Modules\TalentoHumano\Tests\Feature\Recorrido;

use Illuminate\Support\Facades\DB;
use Modules\TalentoHumano\Entities\Convocatoria;
use Modules\TalentoHumano\Support\PropuestaSeleccion;
use Modules\TalentoHumano\Tests\TalentoHumanoTestCase;

/**
 * Umbral, «sin aptos» y vacantes (RF-010, RN-019, RN-020): puntaje total = prueba + entrevista; solo es apto quien alcanza
 * el umbral; si nadie lo alcanza, la política de la convocatoria decide entre proponer al de mayor puntaje o declarar vacante.
 */
class UmbralYSinAptosTest extends TalentoHumanoTestCase
{
    private const UMBRAL = 100;

    /**
     * Convocatoria cerrada con 4 cargos de 1 cupo:
     *  - apto:   candidatos con 130 y 90  (solo el de 130 alcanza el umbral)
     *  - justo:  un candidato con exactamente 100 (el umbral es «mayor o igual»)
     *  - nadie:  candidatos con 80 y 70   (nadie alcanza el umbral → «sin aptos»)
     *  - vacio:  sin postulantes
     *
     * @return array<string, int|array>
     */
    private function escenario(string $politica): array
    {
        $fase = $this->crearFase(['estado' => 'seleccion']);
        $conv = $this->crearConvocatoria($fase, 'cerrada');
        DB::table('th_convocatorias')->where('id', $conv)->update(['umbral' => self::UMBRAL, 'politica_sin_aptos' => $politica]);

        $gestor = $this->actor('gestor');
        $cargos = DB::table('th_cargos')->whereNull('deleted_at')->where('estado', 'activo')->whereNotNull('area_id')->orderBy('id')->limit(4)->get();
        $this->assertCount(4, $cargos, 'la BD de prueba necesita 4 cargos activos');

        $cc = [];
        foreach (['apto', 'justo', 'nadie', 'vacio'] as $i => $clave) {
            $activado = DB::table('th_cargos_activados')->insertGetId([
                'fase_id' => $fase->id, 'cargo_id' => $cargos[$i]->id, 'numero_aprendices' => 1, 'activado_por' => $gestor->person_id,
                'created_at' => now(), 'updated_at' => now(),
            ]);
            $cc[$clave] = DB::table('th_convocatoria_cargos')->insertGetId([
                'convocatoria_id' => $conv, 'cargo_activado_id' => $activado, 'cupos' => 1, 'created_at' => now(), 'updated_at' => now(),
            ]);
        }

        $cuestionario = DB::table('th_cuestionarios')->insertGetId([
            'tipo' => 'prueba_psicotecnica', 'titulo' => 'QA', 'autor_id' => $gestor->person_id, 'estado' => 'vigente', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $entrevista = DB::table('th_entrevistas')->insertGetId([
            'convocatoria_id' => $conv, 'tipo' => 'tecnica', 'fecha_hora' => now()->addDay(), 'lugar' => 'Sala QA', 'created_at' => now(), 'updated_at' => now(),
        ]);

        // [clave, cargo, prueba, entrevista] → total = prueba + entrevista
        $p = [];
        foreach ([
            ['apto_alto', 'apto', 50, 80], ['apto_bajo', 'apto', 40, 50],
            ['justo', 'justo', 40, 60],
            ['nadie_alto', 'nadie', 30, 50], ['nadie_bajo', 'nadie', 30, 40],
        ] as [$clave, $cargo, $prueba, $entr]) {
            $post = $this->crearPostulacion($conv, $this->crearUsuario([])->person_id);
            DB::table('th_postulacion_opciones')->insert([
                'postulacion_id' => $post, 'convocatoria_cargo_id' => $cc[$cargo], 'preferencia' => 1, 'propuesta_trabajo' => 'QA',
                'created_at' => now(), 'updated_at' => now(),
            ]);
            DB::table('th_aplicaciones_prueba')->insert([
                'postulacion_id' => $post, 'cuestionario_id' => $cuestionario, 'estado' => 'presentada', 'fecha_limite' => now()->addDay(),
                'puntaje' => $prueba, 'fecha_presentacion' => now(), 'created_at' => now(), 'updated_at' => now(),
            ]);
            DB::table('th_calificaciones')->insert([
                'entrevista_id' => $entrevista, 'postulacion_id' => $post, 'evaluador_id' => $gestor->person_id, 'cuestionario_id' => $cuestionario,
                'puntaje' => $entr, 'concepto' => 'apto', 'created_at' => now(), 'updated_at' => now(),
            ]);
            $p[$clave] = $post;
        }

        return ['conv' => $conv, 'cc' => $cc, 'p' => $p];
    }

    private function calculo(int $conv): object
    {
        return PropuestaSeleccion::calcular(Convocatoria::findOrFail($conv));
    }

    public function test_puntaje_total_y_umbral_politica_mayor_puntaje(): void
    {
        $e = $this->escenario('mayor_puntaje');
        $c = $this->calculo($e['conv']);

        $this->assertSame(130.0, (float) $c->totales[$e['p']['apto_alto']]->total, 'total = prueba 50 + entrevista 80');
        $this->assertSame(self::UMBRAL, (int) $c->umbral);
        $this->assertSame('mayor_puntaje', $c->politica);

        // Cargo con aptos: se propone al de 130; el de 90 no alcanza el umbral y no se propone
        $apto = $c->cargos[$e['cc']['apto']];
        $this->assertSame([$e['p']['apto_alto']], $apto->propuestos);
        $this->assertFalse($apto->sin_aptos);
        $this->assertFalse($apto->vacante);

        // Total exactamente igual al umbral: es apto (no cuenta como «sin aptos»)
        $justo = $c->cargos[$e['cc']['justo']];
        $this->assertSame([$e['p']['justo']], $justo->propuestos);
        $this->assertFalse($justo->sin_aptos, 'un total igual al umbral es apto');

        // Nadie alcanza el umbral + mayor_puntaje: se propone al de mayor puntaje (80) marcado como «sin aptos»
        $nadie = $c->cargos[$e['cc']['nadie']];
        $this->assertTrue($nadie->sin_aptos);
        $this->assertFalse($nadie->vacante);
        $this->assertSame([$e['p']['nadie_alto']], $nadie->propuestos);

        // Sin postulantes: vacante aunque la política sea mayor_puntaje
        $vacio = $c->cargos[$e['cc']['vacio']];
        $this->assertTrue($vacio->vacante);
        $this->assertSame([], $vacio->propuestos);
    }

    public function test_politica_declarar_vacante(): void
    {
        $e = $this->escenario('declarar_vacante');
        $c = $this->calculo($e['conv']);

        // Con aptos nada cambia
        $this->assertSame([$e['p']['apto_alto']], $c->cargos[$e['cc']['apto']]->propuestos);
        $this->assertSame([$e['p']['justo']], $c->cargos[$e['cc']['justo']]->propuestos);

        // Nadie alcanza el umbral: no se propone a nadie y el cargo queda vacante
        $nadie = $c->cargos[$e['cc']['nadie']];
        $this->assertTrue($nadie->vacante);
        $this->assertFalse($nadie->sin_aptos);
        $this->assertSame([], $nadie->propuestos);
        $this->assertTrue($c->cargos[$e['cc']['vacio']]->vacante);
    }

    public function test_umbral_cero_deja_a_todos_aptos(): void
    {
        $e = $this->escenario('declarar_vacante');
        DB::table('th_convocatorias')->where('id', $e['conv'])->update(['umbral' => 0]);
        $nadie = $this->calculo($e['conv'])->cargos[$e['cc']['nadie']];

        $this->assertFalse($nadie->vacante);
        $this->assertSame([$e['p']['nadie_alto']], $nadie->propuestos);
    }

    public function test_sincronizar_guarda_la_propuesta_segun_la_politica(): void
    {
        $e = $this->escenario('declarar_vacante');
        PropuestaSeleccion::sincronizar(Convocatoria::findOrFail($e['conv']));
        $this->assertFalse(DB::table('th_selecciones')->where('convocatoria_cargo_id', $e['cc']['nadie'])->exists(), 'declarar_vacante: sin propuesta');
        $this->assertTrue(DB::table('th_selecciones')->where('convocatoria_cargo_id', $e['cc']['apto'])->where('estado', 'propuesta')->exists());

        DB::table('th_convocatorias')->where('id', $e['conv'])->update(['politica_sin_aptos' => 'mayor_puntaje']);
        PropuestaSeleccion::sincronizar(Convocatoria::findOrFail($e['conv']));
        $fila = DB::table('th_selecciones')->where('convocatoria_cargo_id', $e['cc']['nadie'])->first();
        $this->assertNotNull($fila, 'mayor_puntaje: propuesta del mejor sin aptos');
        $this->assertSame($e['p']['nadie_alto'], (int) $fila->postulacion_id);
        $this->assertSame('propuesta', $fila->estado);
    }

    private function nombreCargo(int $cc): string
    {
        return DB::table('th_convocatoria_cargos as cc')->join('th_cargos_activados as ca', 'ca.id', '=', 'cc.cargo_activado_id')
            ->join('th_cargos as c', 'c.id', '=', 'ca.cargo_id')->where('cc.id', $cc)->value('c.nombre');
    }

    public function test_acta_de_seleccionados_con_cargos_vacantes(): void
    {
        $e = $this->escenario('declarar_vacante');
        $fase = DB::table('th_convocatorias')->where('id', $e['conv'])->value('fase_id');
        $acta = fn () => DB::table('th_actas')->where('tipo', 'seleccionados')->where('fase_id', $fase);
        $persona = fn (string $clave) => (int) DB::table('th_postulaciones')->where('id', $e['p'][$clave])->value('person_id');

        // 1. Con los cargos sin validar el acta no se publica
        $this->comoActor('gestor')->post("/talento-humano/fases/{$fase}/acta/publicar")->assertSessionHas('error');
        $this->assertFalse($acta()->exists(), 'sin cargos validados no hay acta');

        // 2. El Instructor de TH valida: aptos a su cargo; «nadie» y «vacío» se declaran vacantes
        $this->comoActor('instructorTh');
        $this->post("/talento-humano/seleccion/validar/{$e['cc']['apto']}", ['candidatos_ids' => [$e['p']['apto_alto']]])->assertSessionHasNoErrors();
        $this->post("/talento-humano/seleccion/validar/{$e['cc']['justo']}", ['candidatos_ids' => [$e['p']['justo']]])->assertSessionHasNoErrors();
        $this->post("/talento-humano/seleccion/validar/{$e['cc']['nadie']}", ['candidatos_ids' => []])->assertSessionHasNoErrors();
        $this->post("/talento-humano/seleccion/validar/{$e['cc']['vacio']}", ['candidatos_ids' => []])->assertSessionHasNoErrors();

        // 3. Los 3 no seleccionados quedan pendientes del comité y bloquean el acta
        $this->comoActor('gestor')->post("/talento-humano/fases/{$fase}/acta/publicar")->assertSessionHas('error');
        $this->assertFalse($acta()->exists(), 'con casos del comité pendientes no hay acta');
        $this->get("/talento-humano/fases/{$fase}/acta")->assertOk()
            ->assertSee($this->nombreCargo($e['cc']['nadie']))->assertSee($this->nombreCargo($e['cc']['vacio']));

        // 4. El comité (Líder) reubica a uno en el cargo vacante «nadie»; los otros dos quedan sin cargo
        $this->soloLiderDePrueba();
        $conv = Convocatoria::findOrFail($e['conv']);
        $integrantes = \Modules\TalentoHumano\Support\ComiteReubicacion::integrantes($conv)->pluck('id')->map(fn ($v) => (int) $v)->all();
        $this->assertNotEmpty($integrantes);
        $activadoNadie = (int) DB::table('th_convocatoria_cargos')->where('id', $e['cc']['nadie'])->value('cargo_activado_id');
        $this->assertCount(3, \Modules\TalentoHumano\Support\ComiteReubicacion::pendientes($conv));
        $activadoVacio = (int) DB::table('th_convocatoria_cargos')->where('id', $e['cc']['vacio'])->value('cargo_activado_id');
        $conCupo = \Modules\TalentoHumano\Support\ComiteReubicacion::vacantes($conv)->map(fn ($v) => (int) $v['cargo_activado']->id)->sort()->values()->all();
        $this->assertSame(collect([$activadoNadie, $activadoVacio])->sort()->values()->all(), $conCupo, 'los dos cargos declarados vacantes tienen cupo libre para el comité');

        $reub = fn (string $clave, string|int $cargo, string $just) => $this->comoActor('lider')->post('/talento-humano/seleccion/reubicaciones', [
            'postulacion_id' => $e['p'][$clave], 'cargo_activado_id' => (string) $cargo, 'participantes' => $integrantes,
            'fecha_reunion' => today()->toDateString(), 'justificacion' => $just,
        ]);
        $reub('nadie_alto', $activadoNadie, 'Reubicado en el cargo que quedó vacante')->assertSessionHasNoErrors();
        $reub('apto_bajo', 'sin_cargo', 'Sin vacante compatible')->assertSessionHasNoErrors();
        $reub('nadie_bajo', 'sin_cargo', 'Sin vacante compatible')->assertSessionHasNoErrors();
        $this->assertCount(0, \Modules\TalentoHumano\Support\ComiteReubicacion::pendientes($conv));

        // 5. Acta: «nadie» ya no es vacante (lo cubrió el comité); «vacío» sí
        $this->comoActor('gestor')->get("/talento-humano/fases/{$fase}/acta")->assertOk()->assertSee($this->nombreCargo($e['cc']['vacio']));
        $this->post("/talento-humano/fases/{$fase}/acta/publicar")->assertSessionHasNoErrors()->assertSessionHas('success');

        $publicada = $acta()->first();
        $this->assertNotNull($publicada);
        $contenido = is_string($publicada->contenido) ? json_decode($publicada->contenido, true) : (array) $publicada->contenido;
        $this->assertSame([$this->nombreCargo($e['cc']['vacio'])], array_values($contenido['vacantes']), 'solo el cargo sin cubrir figura como vacante');

        // 6. Asignaciones «asignada»: 2 por el acta y 1 por reubicación; los vacantes y sin cargo no generan asignación
        $asig = \Modules\TalentoHumano\Entities\Asignacion::where('fase_id', $fase)->get();
        $this->assertCount(3, $asig);
        $this->assertSame(['asignada'], $asig->pluck('estado')->unique()->all());
        $this->assertEqualsCanonicalizing([$persona('apto_alto'), $persona('justo'), $persona('nadie_alto')], $asig->pluck('person_id')->all());
        $this->assertSame('reubicacion', $asig->firstWhere('person_id', $persona('nadie_alto'))->origen);
        $this->assertSame('acta', $asig->firstWhere('person_id', $persona('apto_alto'))->origen);
        $this->assertSame((int) DB::table('th_cargos_activados')->where('id', $activadoNadie)->value('cargo_id'), (int) $asig->firstWhere('person_id', $persona('nadie_alto'))->cargo_id);

        // 7. Estado de la fase y la convocatoria, y no se publica dos veces
        $this->assertSame('empalme', DB::table('th_fases')->where('id', $fase)->value('estado'));
        $this->assertSame('finalizada', DB::table('th_convocatorias')->where('id', $e['conv'])->value('estado'));
        $this->post("/talento-humano/fases/{$fase}/acta/publicar")->assertSessionHas('error');
        $this->assertSame(1, $acta()->count());
        $this->assertCount(3, \Modules\TalentoHumano\Entities\Asignacion::where('fase_id', $fase)->get());
    }

    public function test_validar_cargo_sin_aptos_y_declarar_vacante_por_http(): void
    {
        $e = $this->escenario('mayor_puntaje');
        $this->comoActor('instructorTh');

        foreach (['apto', 'justo', 'nadie', 'vacio'] as $clave) {
            $this->get("/talento-humano/seleccion/validar/{$e['cc'][$clave]}")->assertOk();
        }

        // «Sin aptos» con mayor_puntaje: declararlo vacante en vez de aceptar la propuesta es un ajuste y exige justificación
        $this->post("/talento-humano/seleccion/validar/{$e['cc']['nadie']}", ['candidatos_ids' => []])->assertSessionHasErrors('justificacion');
        $this->assertFalse(DB::table('th_selecciones')->where('convocatoria_cargo_id', $e['cc']['nadie'])->whereIn('estado', ['validada', 'ajustada'])->exists());

        $this->post("/talento-humano/seleccion/validar/{$e['cc']['nadie']}", ['candidatos_ids' => [], 'justificacion' => 'Nadie alcanza el umbral'])->assertSessionHasNoErrors();
        $sel = DB::table('th_selecciones')->where('convocatoria_cargo_id', $e['cc']['nadie'])->whereIn('estado', ['validada', 'ajustada'])->first();
        $this->assertNotNull($sel);
        $this->assertNull($sel->postulacion_id, 'cargo declarado vacante: selección sin postulación (RN-020)');

        // Cargo sin postulantes: se declara vacante sin justificación porque coincide con la propuesta
        $this->post("/talento-humano/seleccion/validar/{$e['cc']['vacio']}", ['candidatos_ids' => []])->assertSessionHasNoErrors();
        $sel = DB::table('th_selecciones')->where('convocatoria_cargo_id', $e['cc']['vacio'])->whereIn('estado', ['validada', 'ajustada'])->first();
        $this->assertNotNull($sel);
        $this->assertNull($sel->postulacion_id);

        // Un cargo con apto: aceptar la propuesta no necesita justificación
        $this->post("/talento-humano/seleccion/validar/{$e['cc']['apto']}", ['candidatos_ids' => [$e['p']['apto_alto']]])->assertSessionHasNoErrors();
        $this->assertSame('validada', DB::table('th_selecciones')->where('convocatoria_cargo_id', $e['cc']['apto'])->whereIn('estado', ['validada', 'ajustada'])->value('estado'));

        // Los cargos vacantes quedan registrados como vacantes en el cálculo
        $c = $this->calculo($e['conv']);
        $this->assertTrue($c->cargos[$e['cc']['nadie']]->validado);
        $this->assertSame('seleccionado', DB::table('th_postulaciones')->where('id', $e['p']['apto_alto'])->value('estado'));
    }
}
