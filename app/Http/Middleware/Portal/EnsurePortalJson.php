<?php

namespace App\Http\Middleware\Portal;

use App\Http\Portal\PortalException;
use Closure;
use Illuminate\Http\Request;

/**
 * Le corps des requetes d'ecriture doit etre du JSON valide.
 * - Content-Type autre que application/json -> 415 ;
 * - JSON illisible -> 422, avec le detail de l'erreur.
 */
class EnsurePortalJson
{

    public function handle(Request $request, Closure $next)
    {
        if (!in_array($request->getMethod(), ['POST', 'PUT', 'PATCH'], true)) {
            return $next($request);
        }

        if (!$request->isJson()) {
            throw PortalException::unsupportedMediaType();
        }

        $contenu = $request->getContent();

        if (trim($contenu) === '' || !is_array(json_decode($contenu, true)) || json_last_error() !== JSON_ERROR_NONE) {
            throw PortalException::validation(
                ['body' => ['Le corps de la requête doit être un objet JSON valide.']],
                'Le corps de la requête n\'est pas un JSON valide.'
            );
        }

        return $next($request);
    }

}
