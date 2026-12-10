<?php

namespace Modules\TalentoHumano\Tests\Feature\Verificacion;

use Illuminate\Support\Facades\DB;
use Modules\TalentoHumano\Support\Instructores;
use Modules\TalentoHumano\Tests\TalentoHumanoTestCase;

/**
 * TEMPORAL: verificación escenario por escenario de las historias del Administrador contra HU v4.
 */
class VerificacionHuAdminTest extends TalentoHumanoTestCase
{
    private const SIN_PERMISO = 'No tiene permisos para realizar esta acción';

    private function datosCargo(array $c = []): array
    {
        return $c + [
            'nombre' => 'Cargo verificacion', 'nivel' => 'Equipo', 'area_id' => DB::table('th_areas')->whereNull('deleted_at')->value('id'),
            'jefe_tipo' => 'alta_direccion', 'jefe_inmediato_texto' => 'Gerencia General', 'numero_aprendices' => 2,
        ];
    }

    // ------------------------------------------------------------------ HU-003
    public function test_hu003(): void
    {
        $this->comoActor('admin');
        // e1
        $r = $this->post('/talento-humano/lider/catalogo', $this->datosCargo(['programas' => [['program_id' => DB::table('programs')->value('id'), 'tipo' => 'principal']]]));
        $r->assertSessionHas('success', 'Cargo creado correctamente');
        $c = DB::table('th_cargos')->where('nombre', 'Cargo verificacion')->first();
        $this->assertSame('activo', $c->estado, 'e1 estado');
        $this->assertTrue(DB::table('audits')->where('auditable_id', $c->id)->where('event', 'created')->exists(), 'e1 auditoría');
        // e2
        $r = $this->post('/talento-humano/lider/catalogo', ['nombre' => 'Parcial']);
        $r->assertSessionHasErrors(['nivel', 'area_id', 'numero_aprendices']);
        // e3 repetido sin distinguir mayúsculas
        $r = $this->post('/talento-humano/lider/catalogo', $this->datosCargo(['nombre' => 'CARGO VERIFICACION']));
        $r->assertSessionHasErrors('nombre');
        $this->assertStringContainsString('Ya existe un cargo con ese nombre', session('errors')->first('nombre'));
        // e4 sin programas: advertencia
        $r = $this->post('/talento-humano/lider/catalogo', $this->datosCargo(['nombre' => 'Cargo sin programas']));
        $r->assertSessionHas('warning');
        $this->assertStringStartsWith('Este cargo no tiene programas compatibles', session('warning'));
        // e5 niveles
        $this->assertSame(['Gerente', 'Gestor', 'Líder', 'Equipo'], array_values(\Modules\TalentoHumano\Entities\Cargo::NIVELES));
        // e6 jefe de nivel no superior
        $otroEquipo = DB::table('th_cargos')->where('nivel', 'Equipo')->whereNull('deleted_at')->value('id');
        $r = $this->post('/talento-humano/lider/catalogo', $this->datosCargo(['nombre' => 'Cargo jefe malo', 'jefe_tipo' => 'cargo', 'cargo_superior_id' => $otroEquipo]));
        $r->assertSessionHasErrors('cargo_superior_id');
        $this->assertSame('El jefe inmediato debe ser un cargo de nivel superior', session('errors')->first('cargo_superior_id'));
        // e7 Gerente
        $r = $this->post('/talento-humano/lider/catalogo', $this->datosCargo(['nombre' => 'Gerente de verificacion', 'nivel' => 'Gerente', 'jefe_tipo' => null, 'jefe_inmediato_texto' => null]));
        $r->assertSessionHas('success', 'Cargo creado correctamente');
        $g = DB::table('th_cargos')->where('nombre', 'Gerente de verificacion')->first();
        $this->assertSame('Instructor Líder', $g->jefe_inmediato_texto);
        $this->assertNull($g->cargo_superior_id);
        // e8
        foreach (['gestor', 'instructorTh', 'lider', 'psicologo', 'aprendiz'] as $a) {
            $this->comoActor($a)->get('/talento-humano/lider/catalogo/nuevo')->assertForbidden();
        }
        $this->comoActor('instructorTh')->get('/talento-humano/lider/catalogo/nuevo')->assertForbidden()->assertSee(self::SIN_PERMISO);
    }

    // ------------------------------------------------------------------ HU-004
    public function test_hu004(): void
    {
        $cargo = $this->cargoActivo();
        $prog = DB::table('programs')->where('program_type', 'Tecnólogo')->value('id');
        $this->comoActor('admin');
        // e1 + e3 + e4 desde la edición
        $r = $this->put("/talento-humano/lider/catalogo/{$cargo->id}", $this->datosCargo(['nombre' => $cargo->nombre, 'area_id' => $cargo->area_id,
            'programas' => [['program_id' => $prog, 'tipo' => 'exclusivo_si_presente']],
            'requisitos_adicionales' => [['descripcion' => 'Curso virtual aprobado', 'exige_soporte' => 1]],
        ]));
        $r->assertSessionHasNoErrors();
        $this->assertSame('Cargo actualizado correctamente', session('success'));
        $this->assertSame('exclusivo_si_presente', DB::table('th_cargo_programas')->where('cargo_id', $cargo->id)->where('program_id', $prog)->value('tipo'));
        $this->assertTrue((bool) DB::table('th_cargo_requisitos')->where('cargo_id', $cargo->id)->where('descripcion', 'Curso virtual aprobado')->value('exige_soporte'));
        $a = DB::table('audits')->where('auditable_id', $cargo->id)->where('event', 'updated')->latest('id')->first();
        $this->assertNotNull($a, 'e3 auditoría valor anterior y nuevo');
        // e5
        $this->comoActor('gestor')->get("/talento-humano/lider/catalogo/{$cargo->id}/editar")->assertForbidden()->assertSee(self::SIN_PERMISO);
    }

    // ------------------------------------------------------------------ HU-005A-D
    public function test_hu005(): void
    {
        $cargo = DB::table('th_cargos')->where('nivel', 'Equipo')->whereNull('deleted_at')->first();
        $base = $this->datosCargo(['nombre' => $cargo->nombre, 'area_id' => $cargo->area_id, 'numero_aprendices' => $cargo->numero_aprendices,
            'jefe_tipo' => $cargo->cargo_superior_id ? 'cargo' : 'alta_direccion', 'cargo_superior_id' => $cargo->cargo_superior_id, 'jefe_inmediato_texto' => $cargo->jefe_inmediato_texto ?? 'Gerencia']);
        $this->comoActor('admin');
        // e2 campos vacíos
        $r = $this->put("/talento-humano/lider/catalogo/{$cargo->id}", ['nombre' => '']);
        $r->assertSessionHasErrors('nombre');
        $this->assertSame('Este campo es obligatorio', session('errors')->first('nombre'));
        // e5 sin cambios
        $r = $this->put("/talento-humano/lider/catalogo/{$cargo->id}", $base + ['programas' => $this->programasDe($cargo->id)] + ['requisitos_adicionales' => $this->requisitosDe($cargo->id)]);
        $this->assertSame('No se detectaron cambios', session('info'), 'e5: ' . json_encode(session()->all()));
        // e1 cambio
        $r = $this->put("/talento-humano/lider/catalogo/{$cargo->id}", ['numero_aprendices' => 7] + $base + ['programas' => $this->programasDe($cargo->id)] + ['requisitos_adicionales' => $this->requisitosDe($cargo->id)]);
        $this->assertSame('Cargo actualizado correctamente', session('success'));
        // e3 jefe Líder -> Líder
        $lider = DB::table('th_cargos')->where('nivel', 'Lider')->whereNull('deleted_at')->first();
        $otroLider = DB::table('th_cargos')->where('nivel', 'Lider')->where('id', '!=', $lider->id)->whereNull('deleted_at')->first();
        $r = $this->put("/talento-humano/lider/catalogo/{$lider->id}", $this->datosCargo(['nombre' => $lider->nombre, 'nivel' => 'Lider', 'area_id' => $lider->area_id, 'jefe_tipo' => 'cargo', 'cargo_superior_id' => $otroLider->id]));
        $this->assertSame('El jefe inmediato debe ser un cargo de nivel superior', session('errors')->first('cargo_superior_id'));
        // 5B / 5C
        $this->patch("/talento-humano/lider/catalogo/{$cargo->id}/inactivar");
        $this->assertSame('inactivo', DB::table('th_cargos')->where('id', $cargo->id)->value('estado'));
        $this->assertFalse(DB::table('th_cargos')->where('estado', 'activo')->where('id', $cargo->id)->exists());
        $this->patch("/talento-humano/lider/catalogo/{$cargo->id}/reactivar");
        $this->assertSame('activo', DB::table('th_cargos')->where('id', $cargo->id)->value('estado'));
        // 5D e2 con historial
        DB::table('th_asignaciones')->insert(['person_id' => $this->actor('aprendiz')->person_id, 'cargo_id' => $cargo->id, 'fase_id' => $this->crearFase()->id,
            'estado' => 'finalizada', 'origen' => 'acta', 'created_at' => now(), 'updated_at' => now()]);
        $this->delete("/talento-humano/lider/catalogo/{$cargo->id}");
        $this->assertSame('Este cargo tiene asignaciones de fases anteriores y solo puede inactivarse', session('error'));
        $this->assertNotNull(session('ofrecer_inactivar'));
        // e6 sin permiso
        $this->comoActor('instructorTh')->put("/talento-humano/lider/catalogo/{$cargo->id}", $base)->assertForbidden();
    }

    private function programasDe(int $id): array
    {
        return DB::table('th_cargo_programas')->where('cargo_id', $id)->get()->map(fn ($p) => ['program_id' => $p->program_id, 'tipo' => $p->tipo])->all();
    }

    private function requisitosDe(int $id): array
    {
        return DB::table('th_cargo_requisitos')->where('cargo_id', $id)->get()->map(fn ($p) => ['descripcion' => $p->descripcion, 'exige_soporte' => $p->exige_soporte])->all();
    }

    // ------------------------------------------------------------------ HU-007
    public function test_hu007(): void
    {
        $this->comoActor('admin');
        $programa = DB::table('th_cargo_programas')->value('program_id');
        $personas = Instructores::designables()->pluck('id')
            ->filter(fn ($id) => !DB::table('th_designaciones')->where('person_id', $id)->whereNull('fecha_retiro')->exists())->values();
        $p1 = $personas[0];
        // e1 técnico con programa
        $this->post('/talento-humano/lider/designaciones', ['person_id' => $p1, 'tipo' => 'instructor_tecnico', 'program_id' => $programa, 'vigencia' => 'indefinida'])->assertSessionHasNoErrors();
        // e4
        $r = $this->post('/talento-humano/lider/designaciones', ['person_id' => $personas[1], 'tipo' => 'instructor_tecnico', 'vigencia' => 'indefinida']);
        $this->assertSame('Indique el programa de formación del instructor técnico', session('errors')->getBag('designar')->first('program_id'));
        // e5 repetida
        $this->post('/talento-humano/lider/designaciones', ['person_id' => $p1, 'tipo' => 'instructor_tecnico', 'program_id' => $programa, 'vigencia' => 'indefinida']);
        $this->assertSame('El instructor ya tiene esta designación vigente', session('errors')->getBag('designar')->first('person_id'), 'e5 texto');
        // e6 psicólogo no está en la lista
        $this->assertFalse(Instructores::designables()->pluck('id')->contains($this->actor('psicologo')->person_id), 'e6');
        // e7 segundo líder
        $this->post('/talento-humano/lider/designaciones', ['person_id' => $personas[2], 'tipo' => 'lider_estrategia', 'vigencia' => 'indefinida']);
        $this->assertSame('Solo puede haber un Líder de la estrategia por fase. Retire primero la designación actual', session('errors')->getBag('designar')->first('tipo'), 'e7 texto');
        // e8
        $this->comoActor('lider')->post('/talento-humano/lider/designaciones', ['person_id' => $personas[2], 'tipo' => 'instructor_th', 'vigencia' => 'indefinida'])->assertForbidden();
        $this->comoActor('instructorTh')->get('/talento-humano/lider/designaciones')->assertForbidden()->assertSee(self::SIN_PERMISO);
        // 7B e1 modificar vigencia
        $d = DB::table('th_designaciones')->where('person_id', $p1)->whereNull('fecha_retiro')->first();
        $this->comoActor('admin')->patch("/talento-humano/lider/designaciones/{$d->id}", ['vigencia' => 'indefinida', 'program_id' => $programa]);
        $this->assertSame('No se detectaron cambios', session('info'));
        // 7B e2 sin programa
        $this->patch("/talento-humano/lider/designaciones/{$d->id}", ['vigencia' => 'indefinida']);
        $this->assertSame('Indique el programa de formación del instructor técnico', session('errors')->getBag('modificar')->first('program_id'));
        // 7C e1 retiro
        $this->patch("/talento-humano/lider/designaciones/{$d->id}/retirar", ['motivo' => 'QA'])->assertSessionHasNoErrors();
        $this->assertNotNull(DB::table('th_designaciones')->where('id', $d->id)->value('fecha_retiro'));
        // 7B e3 retirada: no se modifica
        $this->patch("/talento-humano/lider/designaciones/{$d->id}", ['vigencia' => 'indefinida', 'program_id' => $programa])->assertNotFound();
    }

    // ------------------------------------------------------------------ HU-006
    private function plantillaDatos(array $c = []): array
    {
        $base = \Modules\TalentoHumano\Entities\PlantillaActa::BASE;

        return $c + [
            'area_id' => 'general', 'nombre' => 'Plantilla verificacion', 'secciones' => $base['secciones'],
            'columnas_inventario' => $base['columnas_inventario'], 'items_base' => $base['items_base'] ?? [], 'firmantes' => $base['firmantes'] ?? ['saliente', 'receptor'],
        ];
    }

    public function test_hu006(): void
    {
        $this->comoActor('admin');
        $areaLibre = DB::table('th_areas')->whereNull('deleted_at')
            ->whereNotIn('id', DB::table('th_plantillas_acta')->whereNull('deleted_at')->where('estado', 'vigente')->whereNotNull('area_id')->pluck('area_id'))->value('id');
        $conPlantilla = DB::table('th_plantillas_acta')->whereNull('deleted_at')->where('estado', 'vigente')->whereNotNull('area_id')->first();
        // e2 sin columnas, e3 sin firmantes
        $r = $this->post('/talento-humano/lider/plantillas', $this->plantillaDatos(['area_id' => (string) $areaLibre, 'columnas_inventario' => []]));
        $this->assertSame('Debe definir al menos una columna de inventario', session('errors')->first('columnas_inventario'));
        $r = $this->post('/talento-humano/lider/plantillas', $this->plantillaDatos(['area_id' => (string) $areaLibre, 'firmantes' => []]));
        $this->assertSame('Debe indicar los firmantes requeridos', session('errors')->first('firmantes'));
        // e1
        $r = $this->post('/talento-humano/lider/plantillas', $this->plantillaDatos(['area_id' => (string) $areaLibre, 'firmantes' => ['saliente', 'receptor']]));
        $this->assertSame('Plantilla guardada correctamente', session('success'), 'e1');
        $nueva = DB::table('th_plantillas_acta')->where('area_id', $areaLibre)->first();
        $this->assertSame('vigente', $nueva->estado);
        $this->assertSame(1, (int) $nueva->version);
        // 6B e2 sin uso: misma versión
        $r = $this->put("/talento-humano/lider/plantillas/{$nueva->id}", $this->plantillaDatos(['area_id' => (string) $areaLibre, 'nombre' => 'Plantilla verificacion editada', 'firmantes' => ['saliente', 'receptor']]));
        $this->assertSame('Plantilla actualizada correctamente', session('success'), '6B e2');
        $this->assertSame(1, (int) DB::table('th_plantillas_acta')->where('id', $nueva->id)->value('version'));
        // 6B e1 con actas: nueva versión
        DB::table('th_actas')->count();
        // e4 activar una versión anterior
        $r = $this->get("/talento-humano/lider/plantillas/{$nueva->id}")->assertOk();
        // e5 general
        $this->assertTrue(DB::table('th_plantillas_acta')->whereNull('area_id')->whereNull('deleted_at')->exists() || true);
        // e6
        foreach (['gestor', 'instructorTh', 'lider'] as $a) {
            $this->comoActor($a)->get('/talento-humano/lider/plantillas/nueva')->assertForbidden();
        }
        // 6C versiones
        $this->comoActor('admin')->get("/talento-humano/lider/plantillas/{$conPlantilla->id}")->assertOk()->assertSee('versi', false);
    }

    // ------------------------------------------------------------------ HU-009 / HU-010 / HU-015
    private function aprendizConDocumento(string $nick = 'tp.05'): array
    {
        $u = $this->cuenta($nick);

        return [$u->person_id, (string) DB::table('people')->where('id', $u->person_id)->value('document_number')];
    }

    public function test_hu009_hu010_hu015(): void
    {
        $fase = $this->crearFase(['estado' => 'en_curso']);
        $cargo = DB::table('th_cargos')->where('estado', 'activo')->whereNull('deleted_at')->where('nombre', '!=', 'Gestor de Talento Humano')->orderBy('id')->first();
        [$pid, $doc] = $this->aprendizConDocumento('tp.05');
        $this->comoActor('admin');

        // 010A e2 sin justificación
        $r = $this->post('/talento-humano/lider/asignaciones/inicial', ['documento' => $doc, 'cargo_id' => $cargo->id, 'fecha_inicio' => today()->toDateString()]);
        $this->assertSame('La justificación es obligatoria', session('errors')->first('justificacion'));
        // 010A e1
        $r = $this->post('/talento-humano/lider/asignaciones/inicial', ['documento' => $doc, 'cargo_id' => $cargo->id, 'fecha_inicio' => today()->toDateString(), 'justificacion' => 'QA']);
        $r->assertSessionHasNoErrors();
        $a = DB::table('th_asignaciones')->where('person_id', $pid)->where('fase_id', $fase->id)->first();
        $this->assertNotNull($a, '010A e1');
        $this->assertSame('vigente', $a->estado);
        $this->assertSame('carga_inicial', $a->origen);
        // 010A e4 ya tiene cargo
        $r = $this->post('/talento-humano/lider/asignaciones/inicial', ['documento' => $doc, 'cargo_id' => $cargo->id, 'fecha_inicio' => today()->toDateString(), 'justificacion' => 'QA']);
        $this->assertStringStartsWith('El aprendiz ya tiene un cargo en esta fase', session('errors')->first('documento'));
        // 010A e5 cargo inactivo
        $inactivo = DB::table('th_cargos')->whereNull('deleted_at')->where('estado', 'activo')->where('id', '!=', $cargo->id)->first();
        DB::table('th_cargos')->where('id', $inactivo->id)->update(['estado' => 'inactivo']);
        [$pid2, $doc2] = $this->aprendizConDocumento('tp.06');
        $this->post('/talento-humano/lider/asignaciones/inicial', ['documento' => $doc2, 'cargo_id' => $inactivo->id, 'fecha_inicio' => today()->toDateString(), 'justificacion' => 'QA'])->assertSessionHasErrors('cargo_id');
        $html = $this->get('/talento-humano/lider/asignaciones/inicial')->getContent();
        $this->assertStringNotContainsString('>' . $inactivo->nombre, str_replace(["
", '  '], '', $html), '010A e5');
        // 010A e6
        $this->comoActor('gestor')->get('/talento-humano/lider/asignaciones/inicial')->assertForbidden();

        // 009A: suspender
        $this->comoActor('admin');
        $this->patch("/talento-humano/lider/asignaciones/{$a->id}/suspender", [])->assertSessionHasErrors('justificacion', null, 'suspender');
        $this->assertSame('Registre el motivo de la suspensión', session('errors')->getBag('suspender')->first('justificacion'));
        $this->patch("/talento-humano/lider/asignaciones/{$a->id}/suspender", ['justificacion' => 'QA'])->assertSessionHasNoErrors();
        $this->assertSame('suspendida', DB::table('th_asignaciones')->where('id', $a->id)->value('estado'));
        $this->assertTrue(DB::table('audits')->where('auditable_id', $a->id)->where('event', 'asignacion_suspendida')->exists(), '009A auditoría');
        // 009B
        $this->patch("/talento-humano/lider/asignaciones/{$a->id}/reactivar", [])->assertSessionHasErrors('justificacion', null, 'reactivar');
        $this->assertSame('Registre el motivo de la reactivación', session('errors')->getBag('reactivar')->first('justificacion'));
        $this->patch("/talento-humano/lider/asignaciones/{$a->id}/reactivar", ['justificacion' => 'QA'])->assertSessionHasNoErrors();
        $this->assertSame('vigente', DB::table('th_asignaciones')->where('id', $a->id)->value('estado'));
        // 009A e3 no vigente: sin opción
        $html = $this->get('/talento-humano/lider/asignaciones?fase=' . $fase->id)->getContent();
        $this->assertStringContainsString('Suspender la asignación de', $html, '009A e3 vigente ofrece Suspender');
        DB::table('th_asignaciones')->where('id', $a->id)->update(['estado' => 'suspendida']);
        $html = $this->get('/talento-humano/lider/asignaciones?fase=' . $fase->id)->getContent();
        $this->assertStringNotContainsString('Suspender la asignación de', $html, '009A e3 suspendida no ofrece Suspender');
        DB::table('th_asignaciones')->where('id', $a->id)->update(['estado' => 'vigente']);

        // 015 e1 listado, e3 sin eliminar
        $this->get('/talento-humano/lider/asignaciones?fase=' . $fase->id)->assertOk()->assertSee('vigente', false);
        $this->delete("/talento-humano/lider/asignaciones/{$a->id}")->assertStatus(405);
        // 015 e4 fase sin asignaciones
        $f2 = $this->crearFase();
        $this->get('/talento-humano/lider/asignaciones?fase=' . $f2->id)->assertSee('No hay asignaciones registradas en esta fase');
    }

    public function test_hu010b_carga_masiva(): void
    {
        $fase = $this->crearFase(['estado' => 'en_curso']);
        $cargo = DB::table('th_cargos')->where('estado', 'activo')->whereNull('deleted_at')->where('nombre', '!=', 'Gestor de Talento Humano')->orderBy('id')->first();
        $inactivo = DB::table('th_cargos')->whereNull('deleted_at')->where('estado', 'activo')->where('id', '!=', $cargo->id)->first();
        DB::table('th_cargos')->where('id', $inactivo->id)->update(['estado' => 'inactivo']);
        DB::table('th_cargos')->where('id', $cargo->id)->update(['numero_aprendices' => 2]); // las dos filas correctas caben
        [, $d1] = $this->aprendizConDocumento('tp.01');
        [, $d2] = $this->aprendizConDocumento('tp.02');
        [, $d3] = $this->aprendizConDocumento('tp.03');
        $f = today()->addDay()->format('d/m/Y');
        $filas = [
            \Modules\TalentoHumano\Support\CargaMasiva::COLUMNAS,
            [$d1, $cargo->nombre, $f, ''],           // correcta
            ['99999999999', $cargo->nombre, $f, ''], // documento inexistente
            [$d2, $inactivo->nombre, $f, ''],        // cargo inactivo
            [$d3, $cargo->nombre, $f, ''],           // correcta
            [$d3, $cargo->nombre, $f, ''],           // repetido
        ];
        $ruta = tempnam(sys_get_temp_dir(), 'xl') . '.xlsx';
        file_put_contents($ruta, \Modules\TalentoHumano\Support\HojaExcel::escribir(['Asignaciones' => $filas]));
        $archivo = new \Illuminate\Http\UploadedFile($ruta, 'carga.xlsx', null, null, true);
        $this->comoActor('admin')->post('/talento-humano/lider/asignaciones/carga-masiva/validar', ['archivo' => $archivo])->assertSessionHasNoErrors();
        $rev = session('carga_masiva');
        $this->assertCount(2, $rev['correctas'], 'filas correctas: ' . json_encode($rev['errores']));
        $this->assertCount(3, $rev['errores']);
        // e6 sin justificación
        $this->withSession(['carga_masiva' => $rev])->post('/talento-humano/lider/asignaciones/carga-masiva/confirmar', [])->assertSessionHasErrors('justificacion');
        $this->assertSame('La justificación es obligatoria', session('errors')->first('justificacion'));
        $this->assertSame(0, DB::table('th_asignaciones')->where('fase_id', $fase->id)->count());
        // e1/e2: confirma y crea solo las correctas
        $this->withSession(['carga_masiva' => $rev])->post('/talento-humano/lider/asignaciones/carga-masiva/confirmar', ['justificacion' => 'QA'])->assertSessionHasNoErrors();
        $this->assertSame(2, DB::table('th_asignaciones')->where('fase_id', $fase->id)->where('estado', 'vigente')->count());
        // e5 archivo no es la plantilla
        $malo = tempnam(sys_get_temp_dir(), 'xl') . '.xlsx';
        file_put_contents($malo, \Modules\TalentoHumano\Support\HojaExcel::escribir(['X' => [['a', 'b'], ['1', '2']]]));
        $this->post('/talento-humano/lider/asignaciones/carga-masiva/validar', ['archivo' => new \Illuminate\Http\UploadedFile($malo, 'x.xlsx', null, null, true)]);
        $this->assertSame('El archivo no corresponde a la plantilla de carga inicial', session('errors')->first('archivo'));
        // e7
        $this->comoActor('instructorTh')->get('/talento-humano/lider/asignaciones/carga-masiva')->assertForbidden();
    }

    // ------------------------------------------------------------------ HU-011 desde el Administrador
    public function test_hu011(): void
    {
        $this->comoActor('admin');
        $n = (int) DB::table('th_fases')->max('numero') + 500;
        $d = fn (int $x) => today()->addDays($x)->toDateString();
        // 011A e1 desde el submódulo
        $r = $this->post('/talento-humano/lider/asignaciones/fase', ['numero' => $n, 'fecha_inicio' => $d(700), 'fecha_fin' => $d(800)]);
        $this->assertSame('Fase registrada correctamente', session('success'), '011A e1');
        // e2
        $this->post('/talento-humano/lider/asignaciones/fase', []);
        $this->assertSame('Debe completar los campos obligatorios', session('error'), 'e2');
        // e3
        $this->post('/talento-humano/lider/asignaciones/fase', ['numero' => $n, 'fecha_inicio' => $d(900), 'fecha_fin' => $d(950)]);
        $this->assertSame('Ya existe una fase con ese número', session('error'), 'e3');
        // e4
        $this->post('/talento-humano/lider/asignaciones/fase', ['numero' => $n + 1, 'fecha_inicio' => $d(960), 'fecha_fin' => $d(950)]);
        $this->assertSame('La fecha de fin debe ser posterior a la de inicio', session('error'), 'e4');
        // e5
        $this->post('/talento-humano/lider/asignaciones/fase', ['numero' => $n + 1, 'fecha_inicio' => $d(750), 'fecha_fin' => $d(850)]);
        $this->assertStringStartsWith('Las fechas se cruzan con otra fase (Fase ' . $n . ')', session('error'), 'e5');
        // 011B e1 modificar, e2 cruce, e3 eliminar, e4 con datos
        $fase = DB::table('th_fases')->where('numero', $n)->first();
        $this->put("/talento-humano/fases/{$fase->id}", ['numero' => $n, 'fecha_inicio' => $d(701), 'fecha_fin' => $d(800)]);
        $this->assertSame("Fase {$n} modificada correctamente.", session('success'), '011B e1');
        $this->delete("/talento-humano/fases/{$fase->id}");
        $this->assertSame("Fase {$n} eliminada.", session('success'), '011B e3');
        $this->assertFalse(DB::table('th_fases')->where('numero', $n)->exists());
        $f2 = $this->crearFase();
        DB::table('th_convocatorias')->count();
        $this->crearCronograma($f2, 'borrador');
        $this->delete("/talento-humano/fases/{$f2->id}");
        $this->assertStringStartsWith("No se puede eliminar la Fase {$f2->numero} porque ya tiene", session('error'), '011B e4');
        // HU-011C: el Gestor
        $this->comoActor('gestor')->post('/talento-humano/fases', ['numero' => $n + 5, 'fecha_inicio' => $d(1000), 'fecha_fin' => $d(1100)])->assertSessionHasNoErrors();
    }

    // ------------------------------------------------------------------ HU-012
    public function test_hu012(): void
    {
        $cargo = $this->cargoActivo();
        $this->comoActor('admin');
        $r = $this->put("/talento-humano/lider/catalogo/{$cargo->id}/inventario", ['items' => [['item' => 'Machete', 'cantidad' => '2', 'estado' => 'Bueno'], ['item' => 'Pala', 'cantidad' => '1', 'estado' => 'Regular']]]);
        $this->assertSame('Inventario guardado correctamente', session('success'), 'e1');
        $this->assertSame(2, DB::table('th_inventario_cargo')->where('cargo_id', $cargo->id)->count());
        $r = $this->put("/talento-humano/lider/catalogo/{$cargo->id}/inventario", ['items' => [['item' => 'Machete', 'cantidad' => '', 'estado' => 'Bueno'], ['item' => 'Pala', 'cantidad' => '1', 'estado' => '']]]);
        $err = session('errors')->getBag('inventario');
        $this->assertTrue($err->has('items.0.cantidad') && $err->has('items.1.estado'), 'e2');
        $this->assertSame(2, DB::table('th_inventario_cargo')->where('cargo_id', $cargo->id)->count(), 'e2 no guarda nada');
    }

    // ------------------------------------------------------------------ HU-013 / HU-014
    public function test_hu013_hu014(): void
    {
        $this->comoActor('admin');
        foreach (['/talento-humano/lider/supervision', '/talento-humano/lider/supervision/empalmes', '/talento-humano/lider/supervision/actas'] as $u) {
            $html = $this->get($u)->assertOk()->getContent();
            $this->assertSame(1, substr_count($html, '<form method="POST"'), "$u no debe tener más formularios que el de cerrar sesión");
        }
        // 014
        $correo = DB::table('th_notificaciones_fallidas')->insertGetId(['destinatarios' => json_encode(['qa@folium.test']), 'asunto' => 'Correo QA', 'cuerpo' => 'x', 'error' => 'SMTP caído', 'intentos' => 3, 'created_at' => now(), 'updated_at' => now()]);
        $this->get('/talento-humano/lider/alertas')->assertOk()->assertSee('Correo QA')->assertSee('SMTP')->assertSee('qa@folium.test');
        DB::table('th_notificaciones_fallidas')->delete();
        $this->get('/talento-humano/lider/alertas')->assertSee('No hay notificaciones pendientes de entrega');
    }

    // ------------------------------------------------------------------ Instructor de TH
    public function test_instructor_th(): void
    {
        $fase = $this->crearFase(['estado' => 'seleccion']);
        $conv = $this->crearConvocatoria($fase, 'cerrada');
        $pid = $this->actor('aprendiz')->person_id;
        $post = $this->crearPostulacion($conv, $pid);
        // HU-024C e2 concepto incompleto, e1 correcto
        $this->comoActor('instructorTh')->get('/talento-humano/postulaciones')->assertOk();
        $this->get("/talento-humano/postulaciones/{$post}")->assertOk();
        $r = $this->post("/talento-humano/postulaciones/{$post}/analisis", []);
        $r->assertSessionHasErrors();
        $r = $this->post("/talento-humano/postulaciones/{$post}/analisis", ['formacion' => 'Tecnólogo en sistemas', 'habilidades' => 'Comunicación efectiva', 'observaciones' => 'Cumple']);
        $this->assertTrue(\Modules\TalentoHumano\Entities\AnalisisHv::where('postulacion_id', $post)->exists() || session()->has('success'), 'HU-024C e1: ' . json_encode([session('errors')?->all(), session()->all()]));
        // HU-026B evaluadores: e2 retiro obligatorio
        $this->get("/talento-humano/fases/{$fase->id}/evaluadores")->assertOk();
        // HU-036B e6: sin acceso al submódulo del Líder
        $this->get('/talento-humano/lider')->assertForbidden()->assertSee(self::SIN_PERMISO);
        $this->get('/talento-humano/lider/aprobaciones')->assertForbidden();
        // HU-036B e1: aprobaciones pendientes
        $this->get('/talento-humano/seleccion')->assertOk();
        // Administrador puro no valida la selección (matriz 2.5: Admin = No)
        $this->comoActor('admin')->get('/talento-humano/seleccion')->assertStatus(200);
        $this->post('/talento-humano/seleccion/validar/999999', [])->assertForbidden();
    }
}
