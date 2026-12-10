<?php

namespace Modules\TalentoHumano\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Modules\TalentoHumano\Support\AccesoTH;
use Modules\TalentoHumano\Support\Auditoria;
use Symfony\Component\HttpFoundation\Response;

/**
 * El Gestor de Talento Humano solo maneja la fase en la que trabaja (HU-032, esc. 4): en las rutas con {fase} no abre ni
 * cambia otra escribiendo la dirección. El Administrador, el Líder y el Instructor de TH supervisan todas.
 */
class FaseDelGestor
{
    public function handle(Request $request, Closure $next): Response
    {
        $fase = $request->route('fase');
        $id = (int) (is_object($fase) ? $fase->getKey() : $fase);
        // Una fase que no existe sigue su curso hasta el 404 de siempre
        if ($fase !== null && \Modules\TalentoHumano\Entities\Fase::whereKey($id)->exists() && !AccesoTH::puedeOperarFase($request->user(), $id)) {
            Auditoria::registrarIntentoDenegado($request);
            abort(403, 'No tiene permisos para realizar esta acción');
        }

        return $next($request);
    }
}
