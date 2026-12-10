<?php

namespace Modules\TalentoHumano\Tests\Feature\Verificacion;

use Illuminate\Support\Facades\DB;
use Modules\TalentoHumano\Tests\TalentoHumanoTestCase;

/**
 * HU-060: unidades productivas (consultar, agregar, desactivar y activar).
 */
class VerificacionHu060Test extends TalentoHumanoTestCase
{
    private const RUTA = '/talento-humano/lider/unidades';

    private function datos(array $cambios = []): array
    {
        return $cambios + [
            'name' => 'Unidad de prueba automatizada',
            'sector_id' => \Modules\TalentoHumano\Support\UnidadesProductivas::areasDisponibles()->keys()->first(),
            'description' => 'Descripción de prueba',
            'person_id' => DB::table('employees')->whereNull('deleted_at')->where('state', 'Activo')->value('person_id'),
        ];
    }

    private function crear(): int
    {
        $this->comoActor('admin')->post(self::RUTA, $this->datos())->assertSessionHasNoErrors();

        return (int) DB::table('productive_units')->where('name', 'Unidad de prueba automatizada')->value('id');
    }

    public function test_agregar_validar_y_consultar(): void
    {
        $this->comoActor('admin')->post(self::RUTA, [])->assertSessionHasErrorsIn('unidad', ['name', 'sector_id', 'description', 'person_id']);

        $id = $this->crear();
        $this->assertNotNull(DB::table('productive_units')->where('id', $id)->value('farm_id'));

        $this->comoActor('admin')->post(self::RUTA, $this->datos())
            ->assertSessionHasErrorsIn('unidad', ['name' => 'Ya existe una unidad productiva con ese nombre']);
        $this->comoActor('admin')->get(self::RUTA . '?q=prueba+automatizada')->assertOk()->assertSee('Unidad de prueba automatizada')->assertSee('Mostrando 1–1 de 1');
        $this->comoActor('admin')->get(self::RUTA . '?q=zzzz')->assertSee('No hay resultados');
    }

    public function test_desactivar_oculta_la_unidad_y_activar_la_devuelve(): void
    {
        $id = $this->crear();

        $this->comoActor('admin')->patch(self::RUTA . "/{$id}/estado", ['activa' => 0])->assertSessionHas('success');
        $this->assertTrue(DB::table('th_unidades_inactivas')->where('productive_unit_id', $id)->exists());
        $this->comoActor('admin')->get(self::RUTA . '?estado=inactivas')->assertSee('Unidad de prueba automatizada');
        $this->comoActor('admin')->post(self::RUTA, $this->datos())
            ->assertSessionHasErrorsIn('unidad', ['name' => 'Ya existe una unidad productiva con ese nombre, pero está inactiva']);
        $this->assertNotContains($id, \Modules\TalentoHumano\Support\UnidadesProductivas::activas()->pluck('id')->all());

        $this->comoActor('admin')->patch(self::RUTA . "/{$id}/estado", ['activa' => 1])->assertSessionHas('success');
        $this->assertContains($id, \Modules\TalentoHumano\Support\UnidadesProductivas::activas()->pluck('id')->all());
    }

    public function test_un_area_desactivada_no_se_ofrece(): void
    {
        $sector = DB::table('sectors')->where('name', 'Pecuaria')->value('id');
        $this->assertTrue(\Modules\TalentoHumano\Support\UnidadesProductivas::areasDisponibles()->has($sector));

        DB::table('th_areas')->where('nombre', 'Pecuaria')->update(['activa' => false]);

        $this->assertFalse(\Modules\TalentoHumano\Support\UnidadesProductivas::areasDisponibles()->has($sector));
        $this->comoActor('admin')->post(self::RUTA, $this->datos(['sector_id' => $sector]))
            ->assertSessionHasErrorsIn('unidad', ['sector_id' => 'El área seleccionada no está disponible']);
    }

    public function test_solo_el_administrador(): void
    {
        foreach (['lider', 'gestor', 'aprendiz'] as $actor) {
            $this->comoActor($actor)->get(self::RUTA)->assertForbidden();
            $this->comoActor($actor)->post(self::RUTA, $this->datos())->assertForbidden();
        }
    }
}
