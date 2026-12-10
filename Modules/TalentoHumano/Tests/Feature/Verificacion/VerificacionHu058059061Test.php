<?php

namespace Modules\TalentoHumano\Tests\Feature\Verificacion;

use Illuminate\Support\Facades\DB;
use Modules\TalentoHumano\Entities\PlantillaActa;
use Modules\TalentoHumano\Support\ProgramasFormacion;
use Modules\TalentoHumano\Tests\TalentoHumanoTestCase;

/**
 * HU-058A (agregar área), HU-059A a HU-059D (programas de formación) y HU-061B y HU-061C (estados del inventario).
 */
class VerificacionHu058059061Test extends TalentoHumanoTestCase
{
    private const AREAS = '/talento-humano/lider/parametros/areas';
    private const PROGRAMAS = '/talento-humano/lider/programas';

    // ------------------------------------------------------------------ HU-058A

    public function test_hu058a_agregar_area_y_validaciones(): void
    {
        $this->comoActor('admin')->post(self::AREAS, ['nombre' => '   '])->assertSessionHasErrorsIn('area', ['nombre' => 'Este campo es obligatorio']);

        $this->comoActor('admin')->post(self::AREAS, ['nombre' => 'Área de prueba automatizada', 'descripcion' => 'Descripción'])
            ->assertSessionHas('success')->assertSessionHasNoErrors();
        $id = DB::table('th_areas')->where('nombre', 'Área de prueba automatizada')->value('id');
        $this->assertTrue((bool) DB::table('th_areas')->where('id', $id)->value('activa'));
        $this->comoActor('admin')->get('/talento-humano/lider/parametros?vista=areas')->assertOk()->assertSee('Área de prueba automatizada')->assertSee('Agregar área');
        // Se ofrece en el formulario de cargos y de plantillas
        $this->comoActor('admin')->get('/talento-humano/lider/catalogo/nuevo')->assertSee('Área de prueba automatizada');
        $this->comoActor('admin')->get('/talento-humano/lider/plantillas/nueva')->assertSee('Área de prueba automatizada');

        // Esc. 3: repetido aunque cambien mayúsculas
        $this->comoActor('admin')->post(self::AREAS, ['nombre' => 'ÁREA DE PRUEBA AUTOMATIZADA'])
            ->assertSessionHasErrorsIn('area', ['nombre' => 'Ya existe un área con ese nombre']);
        $this->assertSame(1, DB::table('th_areas')->whereRaw('LOWER(nombre) = ?', ['área de prueba automatizada'])->count());

        // Esc. 4: si está desactivada se ofrece activarla
        DB::table('th_areas')->where('id', $id)->update(['activa' => false]);
        $this->comoActor('admin')->post(self::AREAS, ['nombre' => 'área de prueba automatizada'])
            ->assertSessionHasErrorsIn('area', ['nombre' => 'Ya existe un área con ese nombre, pero está desactivada'])
            ->assertSessionHas('ofrecer_activar', ['id' => $id, 'nombre' => 'Área de prueba automatizada']);
    }

    public function test_hu058a_solo_el_administrador(): void
    {
        foreach (['lider', 'instructorTh', 'gestor', 'aprendiz'] as $actor) {
            $this->comoActor($actor)->post(self::AREAS, ['nombre' => 'Área sin permiso'])->assertForbidden();
        }
        $this->assertFalse(DB::table('th_areas')->where('nombre', 'Área sin permiso')->exists());
    }

    // ------------------------------------------------------------------ HU-059

    private function crearPrograma(string $nombre = 'Tecnología de prueba automatizada'): int
    {
        $this->comoActor('admin')->post(self::PROGRAMAS, ['name' => $nombre])->assertSessionHasNoErrors()->assertSessionHas('success');

        return (int) DB::table('programs')->where('name', mb_strtoupper($nombre))->where('program_type', ProgramasFormacion::TIPO)->value('id');
    }

    public function test_hu059a_agregar_programa_y_validaciones(): void
    {
        $this->comoActor('admin')->post(self::PROGRAMAS, ['name' => '  '])
            ->assertSessionHasErrorsIn('programa', ['name' => 'Este campo es obligatorio']);

        $id = $this->crearPrograma();
        $programa = DB::table('programs')->find($id);
        $this->assertSame('TECNOLOGÍA DE PRUEBA AUTOMATIZADA', $programa->name);
        $this->assertSame(ProgramasFormacion::TIPO, $programa->program_type);
        $this->assertNotContains($id, ProgramasFormacion::inactivos());
        // Se ofrece al indicar qué programas pueden ocupar un cargo
        $this->comoActor('admin')->get('/talento-humano/lider/catalogo/nuevo')->assertSee('TECNOLOGÍA DE PRUEBA AUTOMATIZADA');

        // Esc. 3: repetido aunque cambien mayúsculas; se conserva lo escrito
        $this->comoActor('admin')->post(self::PROGRAMAS, ['name' => 'tecnología de prueba automatizada'])
            ->assertSessionHasErrorsIn('programa', ['name' => 'Ya existe un programa de formación con ese nombre'])
            ->assertSessionHasInput('name', 'tecnología de prueba automatizada');

        // Esc. 4: inactivo → se ofrece activarlo
        $this->comoActor('admin')->patch(self::PROGRAMAS . "/{$id}/estado", ['activo' => 0]);
        $this->comoActor('admin')->post(self::PROGRAMAS, ['name' => 'Tecnología de prueba automatizada'])
            ->assertSessionHasErrorsIn('programa', ['name' => 'Ya existe un programa de formación con ese nombre, pero está inactivo'])
            ->assertSessionHas('ofrecer_activar');

        // El código SOFIA lo asigna el sistema: dos programas nuevos reciben códigos internos distintos
        $otro = $this->crearPrograma('Otro programa de prueba');
        $this->assertGreaterThanOrEqual(ProgramasFormacion::CODIGO_INTERNO_DESDE, $programa->sofia_code);
        $this->assertSame((int) $programa->sofia_code + 1, (int) DB::table('programs')->where('id', $otro)->value('sofia_code'));
    }

    public function test_hu059b_y_c_desactivar_y_activar(): void
    {
        $id = $this->crearPrograma();

        $this->comoActor('admin')->patch(self::PROGRAMAS . "/{$id}/estado", ['activo' => 0])->assertSessionHas('success');
        $this->assertContains($id, ProgramasFormacion::inactivos());
        $this->assertDatabaseHas('audits', ['event' => 'programa_formacion_desactivado']);
        // Esc. 2: no se ofrece en registros nuevos
        $this->comoActor('admin')->get('/talento-humano/lider/catalogo/nuevo')->assertViewHas('programas', fn ($p) => !$p->contains('id', $id));

        $this->comoActor('admin')->patch(self::PROGRAMAS . "/{$id}/estado", ['activo' => 1])->assertSessionHas('success');
        $this->assertNotContains($id, ProgramasFormacion::inactivos());
        $this->assertDatabaseHas('audits', ['event' => 'programa_formacion_activado']);
        $this->comoActor('admin')->get('/talento-humano/lider/catalogo/nuevo')->assertViewHas('programas', fn ($p) => $p->contains('id', $id));
    }

    public function test_hu059b_un_programa_en_uso_lo_conservan_sus_cargos(): void
    {
        $vinculo = DB::table('th_cargo_programas')->first();
        $this->comoActor('admin')->patch(self::PROGRAMAS . "/{$vinculo->program_id}/estado", ['activo' => 0])->assertSessionHas('success');

        // El cargo lo sigue mostrando y el vínculo no se borra
        $this->assertTrue(DB::table('th_cargo_programas')->where('id', $vinculo->id)->exists());
        $nombre = DB::table('programs')->where('id', $vinculo->program_id)->value('name');
        $this->comoActor('admin')->get("/talento-humano/lider/catalogo/{$vinculo->cargo_id}")->assertSee($nombre);
        $this->comoActor('admin')->get("/talento-humano/lider/catalogo/{$vinculo->cargo_id}/editar")->assertSee($nombre);
    }

    public function test_hu059d_consultar_buscar_filtrar_y_paginar(): void
    {
        $id = $this->crearPrograma();
        $this->comoActor('admin')->get(self::PROGRAMAS)->assertOk()->assertSee('Mostrando 1–10 de')->assertSee('Desactivar');
        $this->comoActor('admin')->get(self::PROGRAMAS . '?q=prueba+automatizada')->assertSee('TECNOLOGÍA DE PRUEBA AUTOMATIZADA')->assertSee('Mostrando 1–1 de 1');
        $this->comoActor('admin')->get(self::PROGRAMAS . '?q=zzzzqq')->assertSee('No hay resultados')->assertSee('Borrar la búsqueda');

        $this->comoActor('admin')->patch(self::PROGRAMAS . "/{$id}/estado", ['activo' => 0]);
        $this->comoActor('admin')->get(self::PROGRAMAS . '?estado=inactivos')->assertSee('TECNOLOGÍA DE PRUEBA AUTOMATIZADA')->assertSee('Activar');
        $this->comoActor('admin')->get(self::PROGRAMAS . '?estado=activos&q=prueba+automatizada')->assertSee('No hay resultados');
    }

    public function test_hu059_solo_el_administrador(): void
    {
        $id = DB::table('programs')->where('program_type', 'Tecnólogo')->value('id');
        foreach (['lider', 'instructorTh', 'gestor', 'aprendiz'] as $actor) {
            $this->comoActor($actor)->get(self::PROGRAMAS)->assertForbidden();
            $this->comoActor($actor)->patch(self::PROGRAMAS . "/{$id}/estado", ['activo' => 0])->assertForbidden();
        }
        $this->assertNotContains((int) $id, ProgramasFormacion::inactivos());
    }

    // ------------------------------------------------------------------ HU-061B y HU-061C

    private function plantillaGeneral(): PlantillaActa
    {
        return PlantillaActa::create(PlantillaActa::BASE + ['area_id' => null, 'nombre' => 'Plantilla general de prueba', 'version' => 99, 'estado' => 'inactiva']);
    }

    private function datos(PlantillaActa $p, array $inactivas): array
    {
        $columnas = PlantillaActa::BASE['columnas_inventario'];
        $columnas[1]['inactivas'] = $inactivas;

        return [
            'area_id' => $p->area_id ? (string) $p->area_id : 'general', 'nombre' => $p->nombre,
            'secciones' => json_encode(PlantillaActa::BASE['secciones']), 'columnas_inventario' => json_encode($columnas),
            'items_base' => json_encode([]), 'firmantes' => json_encode(PlantillaActa::BASE['firmantes']),
        ];
    }

    public function test_hu061b_y_c_desactivar_y_activar_un_estado(): void
    {
        $plantilla = PlantillaActa::where('estado', 'vigente')->whereNotIn('id', DB::table('th_actas')->whereNotNull('plantilla_id')->select('plantilla_id'))->first()
            ?? tap($this->plantillaGeneral())->update(['estado' => 'vigente']);

        $this->comoActor('admin')->put("/talento-humano/lider/plantillas/{$plantilla->id}", $this->datos($plantilla, ['Regular']))
            ->assertSessionHasNoErrors()->assertSessionHas('success');
        $vigente = PlantillaActa::deLaMismaArea($plantilla->area_id)->where('estado', 'vigente')->first();
        $this->assertSame(['Bueno', 'Malo'], PlantillaActa::estadosInventario($vigente));
        $this->comoActor('admin')->get("/talento-humano/lider/plantillas/{$vigente->id}/editar")->assertSee('inactivas', false);

        // HU-061C: se vuelve a ofrecer
        $this->comoActor('admin')->put("/talento-humano/lider/plantillas/{$vigente->id}", $this->datos($vigente, []))->assertSessionHasNoErrors();
        $vigente = PlantillaActa::deLaMismaArea($plantilla->area_id)->where('estado', 'vigente')->first();
        $this->assertSame(['Bueno', 'Regular', 'Malo'], PlantillaActa::estadosInventario($vigente));
    }

    public function test_hu061b_debe_quedar_un_estado_activo(): void
    {
        $plantilla = PlantillaActa::where('estado', 'vigente')->first();
        $antes = $plantilla->columnas_inventario;

        $this->comoActor('admin')->put("/talento-humano/lider/plantillas/{$plantilla->id}", $this->datos($plantilla, ['Bueno', 'Regular', 'Malo']))
            ->assertSessionHasErrors(['columnas_inventario.1.inactivas' => 'La lista de estados necesita al menos un estado activo']);
        $this->assertSame($antes, $plantilla->fresh()->columnas_inventario);
    }

    public function test_hu061b_el_estado_inactivo_no_se_acepta_en_inventarios_nuevos(): void
    {
        $this->assertSame(['Bueno', 'Malo'], PlantillaActa::estadosInventario(new PlantillaActa([
            'columnas_inventario' => [['nombre' => 'Estado', 'tipo' => 'lista', 'opciones' => ['Bueno', 'Regular', 'Malo'], 'inactivas' => ['Regular']]],
        ])));
        // Sin plantilla se usan los estados base
        $this->assertSame(['Bueno', 'Regular', 'Malo'], PlantillaActa::estadosInventario(null));
    }

    public function test_hu061_solo_el_administrador_edita_la_plantilla(): void
    {
        $plantilla = PlantillaActa::where('estado', 'vigente')->first();
        foreach (['lider', 'gestor', 'aprendiz'] as $actor) {
            $this->comoActor($actor)->get("/talento-humano/lider/plantillas/{$plantilla->id}/editar")->assertForbidden();
            $this->comoActor($actor)->put("/talento-humano/lider/plantillas/{$plantilla->id}", $this->datos($plantilla, ['Regular']))->assertForbidden();
        }
    }
}
