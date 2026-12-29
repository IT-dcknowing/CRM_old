<?php

namespace App\Http\Portal;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/**
 * Reponses JSON de l'API du Portail Clients.
 *
 * Toute reponse porte un request_id (corps et en-tete X-Request-Id),
 * genere par TaskFlow : c'est la cle de recherche dans portal_api_logs en
 * cas d'incident. L'identifiant de correlation eventuellement envoye par le
 * portail (en-tete X-Request-Id) est renvoye dans X-Client-Request-Id.
 */
class PortalResponse
{

    const PATH = 'api/v1/portal';

    /** La requete vise l'API du portail. */
    public static function isPortalRequest(Request $request): bool
    {
        return $request->is(self::PATH, self::PATH . '/*');
    }

    /** request_id de l'appel, cree au premier besoin. */
    public static function requestId(Request $request): string
    {
        if (!$request->attributes->has('portal_request_id')) {
            $request->attributes->set('portal_request_id', (string) Str::uuid());
        }

        return $request->attributes->get('portal_request_id');
    }

    public static function success(Request $request, array $body, int $status = 200, array $headers = []): JsonResponse
    {
        return self::json($request, array_merge(['success' => true], $body), $status, $headers);
    }

    public static function error(Request $request, PortalException $e): JsonResponse
    {
        $error = ['code' => $e->errorCode, 'message' => $e->getMessage()];

        if ($e->details) {
            $error['details'] = $e->details;
        }

        $request->attributes->set('portal_error_code', $e->errorCode);

        return self::json($request, ['success' => false, 'error' => $error], $e->status, $e->headers);
    }

    private static function json(Request $request, array $body, int $status, array $headers): JsonResponse
    {
        $body['request_id'] = self::requestId($request);

        $response = new JsonResponse($body, $status, $headers, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $response->headers->set('X-Request-Id', $body['request_id']);

        $clientId = self::clientRequestId($request);

        if ($clientId !== null) {
            $response->headers->set('X-Client-Request-Id', $clientId);
        }

        return $response;
    }

    /** Identifiant de correlation du portail, s'il est raisonnable (100 caracteres imprimables). */
    private static function clientRequestId(Request $request): ?string
    {
        $value = $request->headers->get('X-Request-Id');

        return $value !== null && preg_match('/^[\x21-\x7E]{1,100}$/', $value) ? $value : null;
    }

}
