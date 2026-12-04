<?php

namespace Modules\TalentoHumano\Tests\Feature\Recorrido;

use Illuminate\Support\Facades\DB;
use Modules\TalentoHumano\Entities\Convocatoria;
use Modules\TalentoHumano\Entities\Postulacion;
use Modules\TalentoHumano\Support\ComiteReubicacion;
use Modules\TalentoHumano\Tests\TalentoHumanoTestCase;

/**
 * Comité de reubicación sobre cargos declarados vacantes (HU-036, RF-011, RN-022, RN-049).
 *
 * Cargo X (2 cupos, compatible con el programa P1) y cargo Y (1 cupo, compatible con P2), ambos declarados vacantes.
 * Cuatro aprendices no seleccionados: p1, p2 y p4 (programa P1, opción X) y p3 (programa P2, opción Y).
 */
class ReubicacionConVacantesTest extends TalentoHumanoTestCase
{
    private int $conv;
    private int $fase;
    /** @var array<string,int> */
    private array $cc = [];
    /** @var array<string,int> cargo activado */
    private array $act = [];
    /** @var array<string,int> */
    private array $p = [];
    /** @var array<string,int> */
    private array $cargo = [];

    private function escenario(): void
    {
        $fase = $this->crearFase(['estado' => 'seleccion']);
        $this->fase = $fase->id;
        $this->conv = $this->crearConvocatoria($fase, 'cerrada');
        // Umbral inalcanzable y política «declarar vacante»: todos los cargos terminan vacantes
        DB::table('th_convocatorias')->where('id', $this->conv)->update(['umbral' => 999, 'politica_sin_aptos' => 'declarar_vacante']);

        $cursos = DB::table('courses')->orderBy('id')->get(['id', 'program_id'])->unique('program_id')->take(2)->values();
        $this->assertCount(2, $cursos, 'la BD de prueba necesita fichas de dos programas');
        $cargos = DB::table('th_cargos')->whereNull('deleted_at')->where('estado', 'activo')->whereNotNull('area_id')->orderBy('id')->limit(2)->get();
        $gestor = $this->actor('gestor');

        foreach (['X' => [0, 2], 'Y' => [1, 1]] as $clave => [$i, $cupos]) {
            $this->cargo[$clave] = (int) $cargos[$i]->id;
            DB::table('th_cargo_programas')->where('cargo_id', $cargos[$i]->id)->delete();
            DB::table('th_cargo_programas')->insert(['cargo_id' => $cargos[$i]->id, 'program_id' => $cursos[$i]->program_id, 'tipo' => 'principal', 'created_at' => now(), 'updated_at' => now()]);
            $this->act[$clave] = DB::table('th_cargos_activados')->insertGetId([
                'fase_id' => $this->fase, 'cargo_id' => $cargos[$i]->id, 'numero_aprendices' => $cupos, 'activado_por' => $gestor->person_id,
                'created_at' => now(), 'updated_at' => now(),
            ]);
            $this->cc[$clave] = DB::table('th_convocatoria_cargos')->insertGetId([
                'convocatoria_id' => $this->conv, 'cargo_activado_id' => $this->act[$clave], 'cupos' => $cupos, 'created_at' => now(), 'updated_at' => now(),
            ]);
        }

        foreach (['p1' => ['X', 0], 'p2' => ['X', 0], 'p3' => ['Y', 1], 'p4' => ['X', 0]] as $clave => [$cargo, $curso]) {
            $this->p[$clave] = $this->crearPostulacion($this->conv, $this->crearUsuario([])->person_id, ['course_id' => $cursos[$curso]->id]);
            DB::table('th_postulacion_opciones')->insert([
                'postulacion_id' => $this->p[$clave], 'convocatoria_cargo_id' => $this->cc[$cargo], 'preferencia' => 1, 'propuesta_trabajo' => 'QA',
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }

        // El Instructor de TH declara vacantes los dos cargos: los 4 aprendices pasan al comité
        $this->comoActor('instructorTh');
        foreach ($this->cc as $cc) {
            $this->post("/talento-humano/seleccion/validar/{$cc}", ['candidatos_ids' => []])->assertSessionHasNoErrors();
        }
        $this->soloLiderDePrueba();
    }

    private function convocatoria(): Convocatoria
    {
        return Convocatoria::findOrFail($this->conv);
    }

    private function cupos(string $clave): int
    {
        return (int) (ComiteReubicacion::vacantes($this->convocatoria())->first(fn ($v) => (int) $v['cargo_activado']->id === $this->act[$clave])['vacantes'] ?? 0);
    }

    private function decidir(string $aprendiz, string|int $cargo, string $justificacion = '', array $extra = [])
    {
        $integrantes = ComiteReubicacion::integrantes($this->convocatoria())->pluck('id')->map(fn ($v) => (int) $v)->all();

        return $this->comoActor('lider')->post('/talento-humano/seleccion/reubicaciones', $extra + [
            'postulacion_id' => $this->p[$aprendiz], 'cargo_activado_id' => is_string($cargo) && isset($this->act[$cargo]) ? (string) $this->act[$cargo] : (string) $cargo,
            'participantes' => $integrantes, 'fecha_reunion' => today()->toDateString(), 'justificacion' => $justificacion,
        ]);
    }

    public function test_reubicacion_en_cargos_vacantes(): void
    {
        $this->escenario();
        $conv = $this->convocatoria();

        // Punto de partida: los 4 pasan al comité y los cargos declarados vacantes tienen todos sus cupos libres
        $this->assertEqualsCanonicalizing(array_values($this->p), ComiteReubicacion::pendientes($conv)->pluck('id')->map(fn ($v) => (int) $v)->all());
        $this->assertSame(2, $this->cupos('X'));
        $this->assertSame(1, $this->cupos('Y'));
        $this->assertNotEmpty(ComiteReubicacion::integrantes($conv));

        // Compatibilidad por programa de la ficha (RN-049)
        $vacantes = ComiteReubicacion::vacantes($conv)->keyBy(fn ($v) => (int) $v['cargo_activado']->id);
        $caso1 = Postulacion::with('course')->find($this->p['p1']);
        $caso3 = Postulacion::with('course')->find($this->p['p3']);
        $this->assertTrue(ComiteReubicacion::esCompatible($vacantes[$this->act['X']], $caso1));
        $this->assertFalse(ComiteReubicacion::esCompatible($vacantes[$this->act['Y']], $caso1));
        $this->assertTrue(ComiteReubicacion::esCompatible($vacantes[$this->act['Y']], $caso3));
        $this->comoActor('lider')->get('/talento-humano/seleccion/reubicaciones')->assertOk();
        $this->get('/talento-humano/seleccion/reubicaciones?postulacion=' . $this->p['p1'])->assertOk();

        // Solo el Líder registra decisiones
        foreach (['gestor', 'instructorTh', 'aprendiz'] as $actor) {
            $this->comoActor($actor)->post('/talento-humano/seleccion/reubicaciones', ['postulacion_id' => $this->p['p1'], 'cargo_activado_id' => 'sin_cargo', 'participantes' => [1], 'fecha_reunion' => today()->toDateString(), 'justificacion' => 'x'])->assertForbidden();
        }
        $this->assertSame(0, DB::table('th_reubicaciones')->count());

        // Validaciones de la reunión
        $this->decidir('p1', 'X', '', ['fecha_reunion' => today()->subDay()->toDateString()])->assertSessionHasErrors('fecha_reunion');
        $this->decidir('p1', 'X', '', ['participantes' => []])->assertSessionHasErrors('participantes');
        $this->decidir('p1', '')->assertSessionHasErrors('cargo_activado_id');
        $this->decidir('p1', 'sin_cargo', '')->assertSessionHasErrors('justificacion');
        $this->assertSame(0, DB::table('th_reubicaciones')->count());

        // Cargo no compatible: exige justificación; con ella se reubica y consume el cupo
        $this->decidir('p1', 'Y', '')->assertSessionHasErrors('justificacion');
        $this->assertSame(1, $this->cupos('Y'));
        $this->decidir('p1', 'Y', 'Experiencia en el área a pesar del programa')->assertSessionHasNoErrors();
        $this->assertSame('reubicado', DB::table('th_postulaciones')->where('id', $this->p['p1'])->value('estado'));
        $this->assertSame(0, $this->cupos('Y'), 'el cargo Y quedó sin cupos');

        // El cargo sin cupos ya no recibe a nadie, aunque sea compatible
        $this->decidir('p3', 'Y', 'Compatible')->assertSessionHasErrors('cargo_activado_id');
        $this->assertSame('no_seleccionado', DB::table('th_postulaciones')->where('id', $this->p['p3'])->value('estado'));

        // Cargo X con 2 cupos: compatible no necesita justificación; cada reubicación descuenta un cupo
        $this->decidir('p2', 'X')->assertSessionHasNoErrors();
        $this->assertSame(1, $this->cupos('X'));
        $this->decidir('p4', 'X')->assertSessionHasNoErrors();
        $this->assertSame(0, $this->cupos('X'));
        $this->assertSame([], ComiteReubicacion::vacantes($conv)->all(), 'ya no quedan cupos vacantes');

        // p3 queda sin cargo; una decisión ya tomada no se repite
        $this->decidir('p3', 'sin_cargo', 'No hay vacantes compatibles')->assertSessionHasNoErrors();
        $this->assertTrue(DB::table('th_reubicaciones')->where('postulacion_id', $this->p['p3'])->whereNull('cargo_activado_id')->exists());
        $this->assertSame('no_seleccionado', DB::table('th_postulaciones')->where('id', $this->p['p3'])->value('estado'));
        $this->decidir('p1', 'sin_cargo', 'Otra decisión')->assertSessionHas('error');
        $this->assertSame(1, DB::table('th_reubicaciones')->where('postulacion_id', $this->p['p1'])->count());

        // Cada decisión quedó en auditoría con su responsable
        $this->assertSame(4, DB::table('audits')->where('event', 'reubicacion_registrada')->count());
        $this->assertCount(0, ComiteReubicacion::pendientes($conv));
        $this->assertCount(4, ComiteReubicacion::decididas($conv));
        $this->comoActor('lider')->get('/talento-humano/seleccion/reubicaciones')->assertOk();

        // Acta: sin vacantes pendientes; asignaciones solo a los 3 reubicados con cargo
        $this->comoActor('gestor')->post("/talento-humano/fases/{$this->fase}/acta/publicar")->assertSessionHas('success');
        $acta = DB::table('th_actas')->where('tipo', 'seleccionados')->where('fase_id', $this->fase)->first();
        $contenido = json_decode($acta->contenido, true);
        $this->assertSame([], array_values($contenido['vacantes']), 'los dos cargos quedaron cubiertos por el comité');
        $asignadas = DB::table('th_asignaciones')->where('fase_id', $this->fase)->get();
        $this->assertCount(3, $asignadas);
        $this->assertSame(['reubicacion'], $asignadas->pluck('origen')->unique()->all());
        $this->assertSame(1, $asignadas->where('cargo_id', $this->cargo['Y'])->count());
        $this->assertSame(2, $asignadas->where('cargo_id', $this->cargo['X'])->count());
    }

    public function test_cupo_sin_cubrir_sigue_como_vacante_en_el_acta(): void
    {
        $this->escenario();

        // Solo se cubre 1 de los 2 cupos de X y nadie ocupa Y
        $this->decidir('p1', 'X')->assertSessionHasNoErrors();
        foreach (['p2', 'p3', 'p4'] as $p) {
            $this->decidir($p, 'sin_cargo', 'Sin vacante adecuada')->assertSessionHasNoErrors();
        }
        $this->assertSame(1, $this->cupos('X'));
        $this->assertSame(1, $this->cupos('Y'));

        $this->comoActor('gestor')->post("/talento-humano/fases/{$this->fase}/acta/publicar")->assertSessionHas('success');
        $contenido = json_decode(DB::table('th_actas')->where('tipo', 'seleccionados')->where('fase_id', $this->fase)->value('contenido'), true);
        $nombres = DB::table('th_cargos')->whereIn('id', array_values($this->cargo))->pluck('nombre')->all();
        $this->assertEqualsCanonicalizing($nombres, array_values($contenido['vacantes']), 'ambos cargos con cupo libre figuran como vacantes');
        $this->assertSame(1, DB::table('th_asignaciones')->where('fase_id', $this->fase)->count());
    }
}
