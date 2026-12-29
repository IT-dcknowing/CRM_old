<?php

namespace App\Http\Middleware\Portal;

use App\Http\Portal\PortalResponse;
use Closure;
use Illuminate\Http\Request;

/**
 * Attribue a chaque appel de l'API du portail son request_id et note
 * l'heure de debut (duree journalisee par LogPortalRequest).
 */
class AssignPortalRequestId
{

    public function handle(Request $request, Closure $next)
    {
        PortalResponse::requestId($request);
        $request->attributes->set('portal_started_at', microtime(true));

        $response = $next($request);

        // Toute reponse porte l'identifiant, y compris celles d'un middleware interne
        $response->headers->set('X-Request-Id', PortalResponse::requestId($request));

        return $response;
    }

}
