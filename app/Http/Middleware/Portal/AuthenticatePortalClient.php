<?php

namespace App\Http\Middleware\Portal;

use App\Http\Portal\PortalException;
use App\Services\Tickets\ApiKeyManager;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Symfony\Component\HttpFoundation\IpUtils;

/**
 * Authentifie le Portail Clients par sa cle API (Authorization: Bearer).
 *
 * - cle absente ou inconnue -> 401 UNAUTHENTICATED ;
 * - cle revoquee, ou IP hors de la liste autorisee -> 403 FORBIDDEN ;
 * - plus de 60 appels par minute pour une cle -> 429 RATE_LIMITED ;
 * - plus de 20 echecs d'authentification par minute depuis une IP -> 429,
 *   pour freiner l'essai de cles au hasard.
 *
 * Le client d'API authentifie est place dans les attributs de la requete
 * (portal_client).
 */
class AuthenticatePortalClient
{

    const MAX_PER_MINUTE = 60;

    const MAX_FAILURES_PER_MINUTE = 20;

    public function __construct(private readonly ApiKeyManager $keys)
    {
    }

    public function handle(Request $request, Closure $next)
    {
        $cleEchecs = 'portal-auth-failures:' . $request->ip();

        if (RateLimiter::tooManyAttempts($cleEchecs, self::MAX_FAILURES_PER_MINUTE)) {
            throw PortalException::rateLimited(RateLimiter::availableIn($cleEchecs));
        }

        $client = $this->keys->find($request->bearerToken());

        if (!$client) {
            RateLimiter::hit($cleEchecs, 60);

            throw PortalException::unauthenticated();
        }

        $request->attributes->set('portal_client', $client);

        if ($client->isRevoked() || !$this->ipAllowed($request->ip(), $client->allowed_ips)) {
            throw PortalException::forbidden();
        }

        $cleDebit = 'portal-api:' . $client->id;

        if (RateLimiter::tooManyAttempts($cleDebit, self::MAX_PER_MINUTE)) {
            throw PortalException::rateLimited(RateLimiter::availableIn($cleDebit));
        }

        RateLimiter::hit($cleDebit, 60);

        // Date du dernier appel, ecrite au plus une fois par minute
        if (!$client->last_used_at || $client->last_used_at->lt(now()->subMinute())) {
            DB::table('api_clients')->where('id', $client->id)->update(['last_used_at' => now()]);
        }

        return $next($request);
    }

    /** Sans liste, toute IP est acceptee ; sinon IP exacte ou plage CIDR. */
    private function ipAllowed(?string $ip, ?array $allowed): bool
    {
        if (empty($allowed)) {
            return true;
        }

        return $ip !== null && IpUtils::checkIp($ip, array_values($allowed));
    }

}
