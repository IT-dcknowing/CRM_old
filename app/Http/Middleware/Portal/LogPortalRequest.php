<?php

namespace App\Http\Middleware\Portal;

use App\Http\Portal\PortalResponse;
use App\Models\PortalApiLog;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * Journal des appels de l'API du portail (portal_api_logs), ecrit apres
 * l'envoi de la reponse.
 *
 * Ni la cle API, ni le corps de la requete (donnees personnelles, pieces
 * jointes) ne sont enregistres : seulement de quoi retrouver et diagnostiquer
 * un appel (request_id, chemin, statut, code d'erreur, ticket, duree).
 */
class LogPortalRequest
{

    public function handle(Request $request, Closure $next)
    {
        return $next($request);
    }

    public function terminate(Request $request, Response $response): void
    {
        try {
            $debut = $request->attributes->get('portal_started_at');
            $client = $request->attributes->get('portal_client');

            PortalApiLog::create([
                'api_client_id' => $client?->id,
                'request_id' => PortalResponse::requestId($request),
                'method' => $request->getMethod(),
                'path' => Str::limit('/' . ltrim($request->path(), '/'), 188, ''),
                'external_id' => $request->attributes->get('portal_external_id'),
                'http_status' => $response->getStatusCode(),
                'error_code' => $request->attributes->get('portal_error_code'),
                'ticket_id' => $request->attributes->get('portal_ticket_id'),
                'ip' => $request->ip(),
                'duration_ms' => $debut ? (int) round((microtime(true) - $debut) * 1000) : null,
            ]);
        } catch (Throwable $e) {
            // Le journal ne doit jamais faire echouer un appel deja traite
            report($e);
        }
    }

}
