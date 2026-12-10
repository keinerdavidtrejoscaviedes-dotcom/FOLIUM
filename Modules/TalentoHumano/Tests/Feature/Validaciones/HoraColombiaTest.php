<?php

namespace Modules\TalentoHumano\Tests\Feature\Validaciones;

use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Route;
use Modules\TalentoHumano\Http\Middleware\HoraColombia;
use Modules\TalentoHumano\Tests\TalentoHumanoTestCase;

/**
 * Talento Humano usa la hora de Colombia aunque el ERP esté configurado en UTC.
 */
class HoraColombiaTest extends TalentoHumanoTestCase
{
    public function test_las_peticiones_del_modulo_usan_la_hora_de_colombia_sin_cambiar_la_del_erp(): void
    {
        date_default_timezone_set('UTC');
        config(['app.timezone' => 'UTC']);
        // 7 de diciembre a las 9:30 p. m. en Colombia ya es 8 de diciembre en UTC
        Carbon::setTestNow(Carbon::parse('2026-12-08 02:30:00', 'UTC'));

        $respuesta = (new HoraColombia())->handle(Request::create('/'), fn () => new Response(now()->format('Y-m-d H:i') . ' ' . today()->toDateString()));

        $this->assertSame('2026-12-07 21:30 2026-12-07', $respuesta->getContent());
        $this->assertSame('UTC', date_default_timezone_get(), 'los demás módulos siguen igual');
        $this->assertSame('UTC', config('app.timezone'));
        Carbon::setTestNow();
    }

    public function test_todas_las_rutas_del_modulo_aplican_la_hora_de_colombia(): void
    {
        $sinHora = collect(Route::getRoutes()->getRoutes())
            ->filter(fn ($ruta) => str_starts_with($ruta->uri(), 'talento-humano'))
            ->reject(fn ($ruta) => in_array(HoraColombia::class, $ruta->gatherMiddleware(), true))
            ->map(fn ($ruta) => $ruta->uri())->values()->all();

        $this->assertSame([], $sinHora);
    }
}
