<?php

namespace Modules\TalentoHumano\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Talento Humano trabaja en hora de Colombia: las fechas se registran, se muestran y se comparan con la hora local.
 * La configuración general del ERP (config/app.php) está en UTC, 5 horas adelantada, y la comparten todos los módulos;
 * por eso el cambio solo dura mientras se atiende una petición o un comando de Talento Humano.
 */
class HoraColombia
{
    public const ZONA = 'America/Bogota';

    public function handle(Request $request, Closure $next): Response
    {
        return self::ejecutar(fn () => $next($request));
    }

    /**
     * Ejecuta la tarea en hora de Colombia y al terminar deja la zona horaria como estaba.
     */
    public static function ejecutar(Closure $tarea): mixed
    {
        $zona = date_default_timezone_get();
        $configurada = config('app.timezone');
        date_default_timezone_set(self::ZONA);
        config(['app.timezone' => self::ZONA]);

        try {
            return $tarea();
        } finally {
            date_default_timezone_set($zona);
            config(['app.timezone' => $configurada]);
        }
    }
}
