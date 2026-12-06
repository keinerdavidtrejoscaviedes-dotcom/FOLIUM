<?php

namespace Modules\TalentoHumano\Tests\Feature\Validaciones;

use Illuminate\Support\Facades\DB;
use Modules\TalentoHumano\Entities\Area;
use Modules\TalentoHumano\Entities\Cargo;
use Modules\TalentoHumano\Entities\NivelCargo;
use Modules\TalentoHumano\Tests\TalentoHumanoTestCase;

/**
 * Niveles jerárquicos y áreas funcionales: se activan y se desactivan; lo desactivado no se ofrece en cargos nuevos
 * pero los cargos existentes lo conservan.
 */
class ParametrosCatalogoTest extends TalentoHumanoTestCase
{
    private function datosCargo(array $extra = []): array
    {
        return $extra + [
            'nombre' => 'Cargo de prueba parametros',
            'nivel' => 'Lider',
            'area_id' => Area::where('activa', true)->orderBy('id')->value('id'),
            'jefe_tipo' => 'alta_direccion',
            'jefe_inmediato_texto' => 'Instructor Lider',
            'numero_aprendices' => 1,
        ];
    }

    public function test_el_lider_consulta_pero_no_cambia_niveles_ni_areas(): void
    {
        $this->comoActor('lider')->get('/talento-humano/lider/parametros')->assertOk()->assertSee('Niveles jerárquicos');
        $this->comoActor('lider')->patch('/talento-humano/lider/parametros/niveles/Equipo', ['activo' => 0])->assertForbidden();
        $this->assertTrue(NivelCargo::where('clave', 'Equipo')->value('activo'));
    }

    public function test_el_administrador_desactiva_y_reactiva_un_nivel(): void
    {
        $this->comoActor('admin')->patch('/talento-humano/lider/parametros/niveles/Equipo', ['activo' => 0])->assertRedirect();
        $this->assertFalse(NivelCargo::where('clave', 'Equipo')->value('activo'));
        $this->assertArrayNotHasKey('Equipo', Cargo::nivelesDisponibles());
        $this->assertArrayHasKey('Equipo', Cargo::nivelesDisponibles('Equipo'), 'Al editar un cargo se conserva su nivel');
        $this->assertTrue(DB::table('audits')->where('event', 'nivel_desactivado')->exists());

        $this->comoActor('admin')->patch('/talento-humano/lider/parametros/niveles/Equipo', ['activo' => 1])->assertRedirect();
        $this->assertArrayHasKey('Equipo', Cargo::nivelesDisponibles());
    }

    public function test_no_se_crea_un_cargo_con_un_nivel_desactivado(): void
    {
        NivelCargo::where('clave', 'Equipo')->update(['activo' => false]);

        $this->comoActor('admin')->post('/talento-humano/lider/catalogo', $this->datosCargo(['nivel' => 'Equipo']))
            ->assertSessionHasErrors(['nivel' => 'El nivel seleccionado no está disponible']);
        $this->assertDatabaseMissing('th_cargos', ['nombre' => 'Cargo de prueba parametros']);

        $this->comoActor('admin')->post('/talento-humano/lider/catalogo', $this->datosCargo())->assertSessionHasNoErrors();
        $this->assertDatabaseHas('th_cargos', ['nombre' => 'Cargo de prueba parametros']);
    }

    public function test_un_cargo_existente_conserva_su_nivel_o_area_desactivados(): void
    {
        $cargo = Cargo::where('estado', 'activo')->where('nivel', 'Lider')->whereNotNull('cargo_superior_id')->firstOrFail();
        NivelCargo::where('clave', 'Lider')->update(['activo' => false]);
        Area::whereKey($cargo->area_id)->update(['activa' => false]);

        $this->comoActor('admin')->put("/talento-humano/lider/catalogo/{$cargo->id}", [
            'nombre' => $cargo->nombre, 'nivel' => 'Lider', 'area_id' => $cargo->area_id, 'jefe_tipo' => 'cargo',
            'cargo_superior_id' => $cargo->cargo_superior_id, 'numero_aprendices' => $cargo->numero_aprendices,
        ])->assertSessionHasNoErrors();
    }

    public function test_no_se_crea_un_cargo_en_un_area_desactivada(): void
    {
        $area = Area::where('activa', true)->orderBy('id')->first();
        $this->comoActor('admin')->patch("/talento-humano/lider/parametros/areas/{$area->id}", ['activa' => 0])->assertRedirect();
        $this->assertFalse($area->fresh()->activa);

        $this->comoActor('admin')->post('/talento-humano/lider/catalogo', $this->datosCargo(['area_id' => $area->id]))
            ->assertSessionHasErrors(['area_id' => 'El área seleccionada no está disponible']);
        $html = $this->comoActor('admin')->get('/talento-humano/lider/catalogo/nuevo')->assertOk()->getContent();
        $this->assertDoesNotMatchRegularExpression('/<option value="' . $area->id . '"[^>]*>\s*' . preg_quote(e($area->nombre), '/') . '/u', $html);
    }

    public function test_desactivar_un_nivel_inactiva_sus_cargos_y_reactivarlo_los_reactiva(): void
    {
        $this->assertGreaterThan(0, Cargo::where('nivel', 'Equipo')->where('estado', 'activo')->count());

        $this->comoActor('admin')->patch('/talento-humano/lider/parametros/niveles/Equipo', ['activo' => 0])->assertSessionHas('success');
        $this->assertSame(0, Cargo::where('nivel', 'Equipo')->where('estado', 'activo')->count());
        $this->assertGreaterThan(0, Cargo::where('nivel', '!=', 'Equipo')->where('estado', 'activo')->count(), 'Los otros niveles no se tocan');
        $this->assertTrue(DB::table('audits')->where('event', 'inactivado')->exists());

        $this->comoActor('admin')->patch('/talento-humano/lider/parametros/niveles/Equipo', ['activo' => 1])->assertRedirect();
        $this->assertGreaterThan(0, Cargo::where('nivel', 'Equipo')->where('estado', 'activo')->count());
    }

    public function test_desactivar_un_area_inactiva_sus_cargos(): void
    {
        $area = Area::where('activa', true)->whereIn('id', Cargo::where('estado', 'activo')->select('area_id'))->orderBy('id')->firstOrFail();
        $otros = Cargo::where('estado', 'activo')->where('area_id', '!=', $area->id)->count();

        $this->comoActor('admin')->patch("/talento-humano/lider/parametros/areas/{$area->id}", ['activa' => 0])->assertSessionHas('success');
        $this->assertSame(0, Cargo::where('area_id', $area->id)->where('estado', 'activo')->count());
        $this->assertSame($otros, Cargo::where('estado', 'activo')->where('area_id', '!=', $area->id)->count());
    }

    public function test_siempre_queda_un_nivel_y_un_area_activos(): void
    {
        NivelCargo::whereNotIn('clave', ['Equipo'])->update(['activo' => false]);
        $this->comoActor('admin')->patch('/talento-humano/lider/parametros/niveles/Equipo', ['activo' => 0])
            ->assertSessionHas('error');
        $this->assertTrue(NivelCargo::where('clave', 'Equipo')->value('activo'));

        $unica = Area::where('activa', true)->orderBy('id')->first();
        Area::where('id', '!=', $unica->id)->update(['activa' => false]);
        $this->comoActor('admin')->patch("/talento-humano/lider/parametros/areas/{$unica->id}", ['activa' => 0])->assertSessionHas('error');
        $this->assertTrue($unica->fresh()->activa);
    }
}
