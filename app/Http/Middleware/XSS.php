<?php

namespace App\Http\Middleware;

use App\Http\Portal\PortalResponse;
use Closure;
use Froiden\Envato\Middleware\XSS as BaseXSS;
use Illuminate\Http\Request;

/**
 * Filtre XSS global de l'application, sauf pour l'API du Portail Clients.
 *
 * L'API du portail recoit du JSON (dont des pieces jointes en base64) qui doit
 * etre conserve tel quel : la descente des balises est faite a l'affichage
 * (echappement Blade), jamais en alterant ce que le client a envoye.
 */
class XSS extends BaseXSS
{

    public function handle(Request $request, Closure $next)
    {
        if (PortalResponse::isPortalRequest($request)) {
            return $next($request);
        }

        return parent::handle($request, $next);
    }

}
