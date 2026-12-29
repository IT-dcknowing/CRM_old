<?php

namespace App\Exceptions;

use App\Http\Portal\PortalResponse;
use Froiden\RestAPI\Handlers\ApiExceptionHandler;
use Throwable;

/**
 * Gestionnaire d'exceptions de l'application.
 *
 * Le paquet froiden/laravel-rest-api installe son propre gestionnaire, qui rend
 * dans son format toute erreur d'une URL /api/*. L'API du Portail Clients
 * (/api/v1/portal) a son propre contrat d'erreur : elle est traitee ici avant
 * lui. Tout le reste (API mobile, pages web) est inchange.
 */
class PortalAwareExceptionHandler extends ApiExceptionHandler
{

    public function render($request, Throwable $e)
    {
        if (PortalResponse::isPortalRequest($request)) {
            return $this->renderPortal($request, $e);
        }

        return parent::render($request, $e);
    }

}
