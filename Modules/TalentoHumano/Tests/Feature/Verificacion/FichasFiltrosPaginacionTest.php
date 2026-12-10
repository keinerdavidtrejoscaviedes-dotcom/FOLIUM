<?php

namespace Modules\TalentoHumano\Tests\Feature\Verificacion;

use Modules\TalentoHumano\Services\FaseService;
use Modules\TalentoHumano\Tests\TalentoHumanoTestCase;

/**
 * Filtros y paginación de "Fichas de la fase". Ambos se aplican en el navegador, así que el servidor
 * debe seguir enviando todas las fichas dentro del formulario para que ninguna marcada se pierda.
 */
class FichasFiltrosPaginacionTest extends TalentoHumanoTestCase
{
    public function test_la_pantalla_ofrece_filtros_paginacion_y_conserva_todas_las_fichas_en_el_formulario(): void
    {
        $fase = $this->crearFase();
        $fichas = app(FaseService::class)->fichasDisponibles();
        $this->assertGreaterThan(10, $fichas->count(), 'La base de pruebas necesita más de una página de fichas');

        $respuesta = $this->comoActor('gestor')->get("/talento-humano/fases/{$fase->id}/fichas");

        $respuesta->assertOk()
            ->assertSee('id="filtro-programa"', false)
            ->assertSee('id="filtro-trimestre"', false)
            ->assertSee('data-ver="marcadas"', false)
            ->assertSee('data-ver="sin-marcar"', false)
            ->assertSee('id="paginacion"', false)
            ->assertSee('const POR_PAGINA = 10;', false);

        foreach ($fichas as $ficha) {
            $respuesta->assertSee('value="' . $ficha->id . '" id="ficha-' . $ficha->id . '"', false);
        }
    }
}
