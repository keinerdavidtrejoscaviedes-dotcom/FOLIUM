<?php

namespace Modules\TalentoHumano\Tests\Feature\Validaciones;

use Illuminate\Support\Facades\DB;
use Modules\TalentoHumano\Tests\TalentoHumanoTestCase;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Validaciones negativas y casos borde: campos obligatorios, formatos, duplicados, transiciones no permitidas e IDs
 * inexistentes (404, nunca 500).
 */
class ValidacionesYCasosBordeTest extends TalentoHumanoTestCase
{
    // ---------------------------------------------------------------- Fases (HU-011)

    public static function fasesInvalidas(): array
    {
        $hoy = fn (int $d) => now()->addDays($d)->toDateString();

        return [
            'sin datos' => [[], ['numero', 'fecha_inicio', 'fecha_fin']],
            'número no entero' => [['numero' => 'abc', 'fecha_inicio' => $hoy(1), 'fecha_fin' => $hoy(9)], ['numero']],
            'número cero' => [['numero' => 0, 'fecha_inicio' => $hoy(1), 'fecha_fin' => $hoy(9)], ['numero']],
            'fecha inválida' => [['numero' => 7001, 'fecha_inicio' => '2026-02-31', 'fecha_fin' => $hoy(9)], ['fecha_inicio']],
            'fin antes de inicio' => [['numero' => 7001, 'fecha_inicio' => $hoy(9), 'fecha_fin' => $hoy(1)], ['fecha_fin']],
            'inicio en el pasado' => [['numero' => 7001, 'fecha_inicio' => $hoy(-3), 'fecha_fin' => $hoy(9)], ['fecha_inicio']],
        ];
    }

    #[DataProvider('fasesInvalidas')]
    public function test_fase_invalida_no_se_registra(array $datos, array $errores): void
    {
        $antes = DB::table('th_fases')->count();
        $this->comoActor('gestor')->post('/talento-humano/fases', $datos)->assertSessionHasErrors($errores, null, 'registrar');
        $this->assertSame($antes, DB::table('th_fases')->count());
    }

    public function test_fase_con_numero_duplicado_o_fechas_cruzadas(): void
    {
        $fase = $this->crearFase();

        $this->comoActor('gestor')->post('/talento-humano/fases', [
            'numero' => $fase->numero, 'fecha_inicio' => now()->addDays(400)->toDateString(), 'fecha_fin' => now()->addDays(500)->toDateString(),
        ])->assertSessionHasErrors(['numero'], null, 'registrar');

        $this->post('/talento-humano/fases', [
            'numero' => $fase->numero + 1, 'fecha_inicio' => now()->addDays(10)->toDateString(), 'fecha_fin' => now()->addDays(20)->toDateString(),
        ])->assertSessionHasErrors(['fecha_inicio'], null, 'registrar');
    }

    public function test_fase_sin_datos_del_proceso_se_elimina_y_libera_el_numero(): void
    {
        $fase = $this->crearFase();
        $this->comoActor('gestor')->delete("/talento-humano/fases/{$fase->id}")->assertRedirect(route('talentohumano.fases.index'));
        $this->assertFalse(DB::table('th_fases')->where('id', $fase->id)->exists());
    }

    // ---------------------------------------------------------------- Catálogo de cargos (HU-003, HU-005A)

    public static function cargosInvalidos(): array
    {
        return [
            'nombre vacío' => [['nombre' => '   '], 'nombre'],
            'nombre con números' => [['nombre' => 'Cargo 123'], 'nombre'],
            'nivel fuera de lista' => [['nivel' => 'Director'], 'nivel'],
            'área inexistente' => [['area_id' => 999999], 'area_id'],
            'aprendices cero' => [['numero_aprendices' => 0], 'numero_aprendices'],
            'aprendices más de 50' => [['numero_aprendices' => 51], 'numero_aprendices'],
            'jefe alta dirección con dígitos' => [['jefe_inmediato_texto' => 'Gerente 2'], 'jefe_inmediato_texto'],
            'jefe cargo inexistente' => [['jefe_tipo' => 'cargo', 'cargo_superior_id' => 999999], 'cargo_superior_id'],
        ];
    }

    #[DataProvider('cargosInvalidos')]
    public function test_cargo_invalido_no_se_guarda(array $cambios, string $campo): void
    {
        $datos = $cambios + [
            'nombre' => 'Cargo QA valido',
            'nivel' => 'Equipo',
            'area_id' => DB::table('th_areas')->whereNull('deleted_at')->value('id'),
            'jefe_tipo' => 'alta_direccion',
            'jefe_inmediato_texto' => 'Gerencia General',
            'numero_aprendices' => 2,
        ];
        $antes = DB::table('th_cargos')->count();

        $this->comoActor('admin')->post('/talento-humano/lider/catalogo', $datos)->assertSessionHasErrors($campo);
        $this->assertSame($antes, DB::table('th_cargos')->count());
    }

    public function test_cargo_con_nombre_duplicado_o_jefe_de_menor_nivel(): void
    {
        $existente = $this->cargoActivo();
        $base = [
            'nivel' => 'Gestor', 'area_id' => $existente->area_id, 'jefe_tipo' => 'alta_direccion', 'jefe_inmediato_texto' => 'Gerencia', 'numero_aprendices' => 1,
        ];

        $this->comoActor('admin')->post('/talento-humano/lider/catalogo', $base + ['nombre' => $existente->nombre])->assertSessionHasErrors('nombre');

        $equipo = DB::table('th_cargos')->where('nivel', 'Equipo')->whereNull('deleted_at')->value('id');
        $this->post('/talento-humano/lider/catalogo', ['nombre' => 'Gestor QA', 'jefe_tipo' => 'cargo', 'cargo_superior_id' => $equipo] + $base)
            ->assertSessionHasErrors('cargo_superior_id');
    }

    public function test_cargo_no_puede_ser_su_propio_jefe(): void
    {
        $cargo = $this->cargoActivo();
        $this->comoActor('admin')->put("/talento-humano/lider/catalogo/{$cargo->id}", [
            'nombre' => $cargo->nombre, 'nivel' => $cargo->nivel, 'area_id' => $cargo->area_id, 'jefe_tipo' => 'cargo',
            'cargo_superior_id' => $cargo->id, 'numero_aprendices' => 1,
        ])->assertSessionHasErrors('cargo_superior_id');
    }

    // ---------------------------------------------------------------- Cronograma (HU-020A/B) y su aprobación (HU-035)

    public function test_cronograma_con_fechas_desordenadas_no_se_envia(): void
    {
        $fase = $this->crearFase();
        $etapas = $this->fechasCronograma();
        $etapas['entrevistas'] = $etapas['prueba_psicotecnica'];          // entrevistas antes de terminar la prueba
        $etapas['acta_seleccionados'] = ['inicio' => $etapas['convocatoria']['inicio']];

        $this->comoActor('gestor')->put("/talento-humano/fases/{$fase->id}/cronograma", ['etapas' => $etapas, 'accion' => 'enviar'])
            ->assertSessionHasErrors(['etapas.acta_seleccionados']);
        $this->assertFalse(DB::table('th_cronogramas')->where('fase_id', $fase->id)->where('estado', 'enviado')->exists());
    }

    public function test_cronograma_con_fecha_invalida_o_pasada(): void
    {
        $fase = $this->crearFase();
        $etapas = $this->fechasCronograma();
        $etapas['hojas_vida']['inicio'] = '2026-13-40';
        $this->comoActor('gestor')->put("/talento-humano/fases/{$fase->id}/cronograma", ['etapas' => $etapas, 'accion' => 'borrador'])
            ->assertSessionHasErrors('etapas.hojas_vida');

        $etapas = $this->fechasCronograma(-30);
        $this->put("/talento-humano/fases/{$fase->id}/cronograma", ['etapas' => $etapas, 'accion' => 'enviar'])
            ->assertSessionHasErrors('etapas.convocatoria');
    }

    public function test_cronograma_sin_lider_vigente_no_se_envia_y_avisa(): void
    {
        $fase = $this->crearFase();
        DB::table('th_designaciones')->where('tipo', 'lider_estrategia')->update(['fecha_retiro' => now()->subDay()]);

        $this->comoActor('gestor')->put("/talento-humano/fases/{$fase->id}/cronograma", ['etapas' => $this->fechasCronograma(), 'accion' => 'enviar'])
            ->assertSessionHasErrors('cronograma');
        $this->assertTrue(DB::table('th_alertas')->where('fase_id', $fase->id)->exists(), 'HU-008: no se generó la alerta al Administrador');
    }

    public function test_rechazo_sin_motivo_y_transiciones_no_permitidas(): void
    {
        $fase = $this->crearFase();
        $enviado = $this->crearCronograma($fase, 'enviado');

        $this->comoActor('lider')->patch("/talento-humano/lider/aprobaciones/cronogramas/{$enviado}/rechazar", ['motivo' => ''])
            ->assertSessionHasErrors('motivo');
        $this->patch("/talento-humano/lider/aprobaciones/cronogramas/{$enviado}/rechazar", ['motivo' => str_repeat('x', 1001)])
            ->assertSessionHasErrors('motivo');
        $this->assertSame('enviado', DB::table('th_cronogramas')->where('id', $enviado)->value('estado'));

        $borrador = $this->crearCronograma($this->crearFase(['numero' => $fase->numero + 1, 'fecha_inicio' => now()->addDays(300), 'fecha_fin' => now()->addDays(400)]), 'borrador');
        $this->patch("/talento-humano/lider/aprobaciones/cronogramas/{$borrador}/aprobar")->assertSessionHas('error');
        $this->patch("/talento-humano/lider/aprobaciones/cronogramas/{$borrador}/rechazar", ['motivo' => 'x'])->assertSessionHas('error');
        $this->assertSame('borrador', DB::table('th_cronogramas')->where('id', $borrador)->value('estado'));
    }

    // ---------------------------------------------------------------- Convocatoria (HU-022A/B)

    public function test_convocatoria_sin_cronograma_enviado_esta_bloqueada(): void
    {
        $fase = $this->crearFase();
        $this->comoActor('gestor')->put("/talento-humano/fases/{$fase->id}/convocatoria", ['titulo' => 'QA', 'accion' => 'guardar'])
            ->assertSessionHas('error');
        $this->assertFalse(DB::table('th_convocatorias')->where('fase_id', $fase->id)->exists());
    }

    public function test_fichas_vacias_o_no_tecnologo_se_rechazan(): void
    {
        $fase = $this->crearFase();
        $this->comoActor('gestor')->put("/talento-humano/fases/{$fase->id}/fichas", ['fichas' => []])->assertSessionHasErrors('fichas');

        $noTecnologo = DB::table('courses as c')->join('programs as p', 'p.id', '=', 'c.program_id')
            ->where('p.program_type', '!=', 'Tecnólogo')->value('c.id');
        if ($noTecnologo) {
            $this->put("/talento-humano/fases/{$fase->id}/fichas", ['fichas' => [$noTecnologo]])->assertSessionHasErrors('fichas');
        }
        $this->assertFalse(DB::table('th_fase_fichas')->where('fase_id', $fase->id)->exists());
    }

    // ---------------------------------------------------------------- Pruebas psicotécnicas (HU-039)

    public function test_prueba_sin_titulo_ni_preguntas_o_con_seleccion_incompleta(): void
    {
        $this->comoActor('psicologo')->post('/talento-humano/pruebas-psicotecnicas', [])->assertSessionHasErrors(['titulo', 'preguntas']);
        $this->post('/talento-humano/pruebas-psicotecnicas', [
            'titulo' => 'QA', 'preguntas' => [['tipo' => 'seleccion', 'enunciado' => '¿?', 'opciones' => [['texto' => 'A']]]],
        ])->assertSessionHasErrors('preguntas.0.opciones');
        $this->post('/talento-humano/pruebas-psicotecnicas', [
            'titulo' => 'QA', 'preguntas' => [['tipo' => 'dibujo', 'enunciado' => '¿?']],
        ])->assertSessionHasErrors('preguntas.0.tipo');
    }

    // ---------------------------------------------------------------- Auditoría (HU-002B)

    public function test_auditoria_rechaza_fechas_futuras_o_rango_invertido(): void
    {
        $this->comoActor('superLider');
        $this->get('/talento-humano/lider/auditoria?desde=' . now()->addDays(3)->toDateString())
            ->assertRedirect()->assertSessionHasErrors('desde');
        $this->get('/talento-humano/lider/auditoria?desde=' . now()->toDateString() . '&hasta=' . now()->subDays(3)->toDateString())
            ->assertSessionHasErrors('hasta');
        $this->get('/talento-humano/lider/auditoria/exportar?desde=no-es-fecha')->assertSessionHasErrors('desde');
    }

    // ---------------------------------------------------------------- IDs inexistentes: 404, nunca 500

    public static function idsInexistentes(): array
    {
        return [
            ['gestor', 'GET', '/talento-humano/fases/999999'],
            ['gestor', 'GET', '/talento-humano/fases/999999/cronograma'],
            ['gestor', 'GET', '/talento-humano/fases/999999/convocatoria'],
            ['gestor', 'GET', '/talento-humano/fases/999999/fichas'],
            ['gestor', 'GET', '/talento-humano/fases/999999/cargos'],
            ['gestor', 'GET', '/talento-humano/fases/999999/prueba'],
            ['gestor', 'GET', '/talento-humano/fases/999999/entrevistas'],
            ['gestor', 'GET', '/talento-humano/fases/999999/seleccion'],
            ['gestor', 'GET', '/talento-humano/fases/999999/acta'],
            ['gestor', 'GET', '/talento-humano/fases/999999/empalmes'],
            ['gestor', 'GET', '/talento-humano/fases/999999/evaluadores'],
            ['gestor', 'PUT', '/talento-humano/fases/999999'],
            ['gestor', 'DELETE', '/talento-humano/fases/999999'],
            ['gestor', 'GET', '/talento-humano/postulaciones/999999'],
            ['gestor', 'GET', '/talento-humano/postulaciones/no-numerico'],
            ['gestor', 'GET', '/talento-humano/empalmes/999999'],
            ['gestor', 'GET', '/talento-humano/empalmes/no-numerico'],
            ['gestor', 'GET', '/talento-humano/catalogo/999999'],
            ['gestor', 'GET', '/talento-humano/catalogo/no-numerico'],
            ['instructorTh', 'GET', '/talento-humano/seleccion/validar/999999'],
            ['instructorTh', 'GET', '/talento-humano/seleccion/validar/no-numerico'],
            ['psicologo', 'GET', '/talento-humano/pruebas-psicotecnicas/999999'],
            ['admin', 'GET', '/talento-humano/lider/catalogo/999999'],
            ['admin', 'GET', '/talento-humano/lider/plantillas/999999'],
            ['admin', 'GET', '/talento-humano/lider/asignaciones/999999'],
            ['admin', 'GET', '/talento-humano/lider/aprobaciones/cronogramas/999999'],
            ['admin', 'PATCH', '/talento-humano/lider/designaciones/999999/retirar'],
            ['admin', 'PATCH', '/talento-humano/lider/alertas/999999/leida'],
        ];
    }

    /**
     * Calificar una entrevista ajena o inexistente responde 403 (no revela si existe; HU-042B, RN-064).
     */
    public function test_calificar_entrevista_inexistente_no_revela_su_existencia(): void
    {
        $this->comoActor('psicologo')->get('/talento-humano/entrevistas/999999/calificar/999999')->assertForbidden();
    }

    #[DataProvider('idsInexistentes')]
    public function test_id_inexistente_responde_404(string $actor, string $metodo, string $uri): void
    {
        $respuesta = $this->comoActor($actor)->call($metodo, $uri);
        $e = $respuesta->exception;

        $this->assertSame(404, $respuesta->getStatusCode(),
            "{$metodo} {$uri} respondió {$respuesta->getStatusCode()}" . ($e ? ' → ' . class_basename($e) . ': ' . mb_substr($e->getMessage(), 0, 200) . ' @ ' . basename($e->getFile()) . ':' . $e->getLine() : ''));
    }
}
