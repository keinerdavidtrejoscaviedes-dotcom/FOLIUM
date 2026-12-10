<?php

namespace Modules\TalentoHumano\Tests\Feature\Verificacion;

use Illuminate\Support\Facades\DB;
use Modules\TalentoHumano\Tests\TalentoHumanoTestCase;

/**
 * Cupos en la asignación inicial, avance de la vinculación, caché de las pantallas internas y concepto de hoja de vida
 * con el proceso finalizado.
 */
class VerificacionFallasMediasTest extends TalentoHumanoTestCase
{
    private function asignar(int $fase, int $cargo, string $estado): void
    {
        DB::table('th_asignaciones')->insert([
            'person_id' => $this->crearUsuario(['talentohumano.aprendiz'])->person_id, 'cargo_id' => $cargo, 'fase_id' => $fase,
            'estado' => $estado, 'origen' => 'acta', 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public function test_la_asignacion_inicial_no_supera_los_cupos_del_cargo(): void
    {
        $fase = $this->crearFase(['estado' => 'en_curso']);
        $cargo = DB::table('th_cargos')->where('estado', 'activo')->whereNull('deleted_at')->where('nombre', '!=', 'Gestor de Talento Humano')->orderBy('id')->first();
        DB::table('th_cargos')->where('id', $cargo->id)->update(['numero_aprendices' => 1]);
        $this->asignar($fase->id, $cargo->id, 'vigente');
        $documento = DB::table('users as u')->join('people as p', 'p.id', '=', 'u.person_id')->where('u.nickname', 'tp.01')->value('p.document_number');

        $this->comoActor('admin')->post('/talento-humano/lider/asignaciones/inicial', [
            'documento' => (string) $documento, 'cargo_id' => $cargo->id, 'fecha_inicio' => today()->toDateString(), 'justificacion' => 'QA',
        ])->assertSessionHasErrors('cargo_id');
        $this->assertSame(1, DB::table('th_asignaciones')->where('fase_id', $fase->id)->count());
    }

    public function test_la_vinculacion_no_se_marca_completa_con_aprendices_sin_vincular(): void
    {
        $fase = $this->crearFase(['numero' => (int) DB::table('th_fases')->max('numero') + 700, 'estado' => 'empalme']);
        $this->asignar($fase->id, 24, 'vigente');
        $this->asignar($fase->id, 38, 'asignada');
        $tarjeta = fn () => collect($this->comoActor('superLider')->get(route('talentohumano.lider.tablero'))->viewData('etapas'))->firstWhere('titulo', 'Vinculación');

        $this->assertSame(['1 / 2', 'en_curso'], [$tarjeta()['valor'], $tarjeta()['estado']]);
        DB::table('th_asignaciones')->where('fase_id', $fase->id)->update(['estado' => 'vigente']);
        $this->assertSame(['2 / 2', 'completa'], [$tarjeta()['valor'], $tarjeta()['estado']]);
    }

    public function test_las_pantallas_internas_no_quedan_en_la_cache_del_navegador(): void
    {
        $respuesta = $this->comoActor('gestor')->get('/talento-humano/panel');

        $this->assertStringContainsString('no-store', $respuesta->headers->get('Cache-Control'));
    }

    public function test_con_el_proceso_finalizado_no_se_cambia_el_concepto_de_la_hoja_de_vida(): void
    {
        $fase = $this->crearFase(['estado' => 'empalme']);
        $cronograma = DB::table('th_cronogramas')->insertGetId(['fase_id' => $fase->id, 'estado' => 'aprobado', 'created_at' => now(), 'updated_at' => now()]);
        $convocatoria = DB::table('th_convocatorias')->insertGetId([
            'fase_id' => $fase->id, 'cronograma_id' => $cronograma, 'titulo' => 'QA', 'fecha_apertura' => today()->subDays(20),
            'fecha_cierre' => today()->subDays(5), 'estado' => 'finalizada', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $postulacion = DB::table('th_postulaciones')->insertGetId([
            'convocatoria_id' => $convocatoria, 'person_id' => $this->crearUsuario(['talentohumano.aprendiz'])->person_id,
            'course_id' => DB::table('courses')->value('id'), 'municipality_id' => DB::table('municipalities')->value('id'),
            'estado' => 'seleccionado', 'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->comoActor('instructorTh')->post("/talento-humano/postulaciones/{$postulacion}/analisis", [
            'formacion' => 'Cambio tardío', 'habilidades' => 'Cambio tardío',
        ])->assertSessionHas('error', 'El proceso de selección terminó: el concepto de la hoja de vida no se puede modificar.');
        $this->assertSame(0, DB::table('th_analisis_hv')->where('postulacion_id', $postulacion)->count());
    }
}
