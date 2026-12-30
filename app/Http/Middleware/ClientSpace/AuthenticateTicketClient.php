<?php

namespace App\Http\Middleware\ClientSpace;

use App\Models\ClientAccessToken;
use App\Models\User;
use App\Scopes\CompanyScope;
use Closure;
use Illuminate\Http\Request;

/**
 * Protege l'espace de suivi du client.
 *
 * Le client n'est jamais connecte a l'application interne (pas d'Auth::login) :
 * son identite vit sous une cle de session distincte, posee a l'ouverture d'un
 * lien valide. Le lien est reverifie a chaque page : une revocation ou une
 * expiration coupe l'acces immediatement.
 */
class AuthenticateTicketClient
{

    const SESSION_KEY = 'ticket_client';

    public function handle(Request $request, Closure $next)
    {
        $session = $request->session()->get(self::SESSION_KEY);
        $client = $this->client($session);

        if (!$client) {
            $request->session()->forget(self::SESSION_KEY);

            return redirect()->route('ticket-client.link.form')->with('ticket_client_notice', __('ticket-client.notices.expired'));
        }

        $request->attributes->set('ticket_client', $client);

        $response = $next($request);

        // Pages personnelles : ni cache partage, ni indexation, ni fuite d'URL
        $response->headers->set('Cache-Control', 'no-store, private');
        $response->headers->set('X-Robots-Tag', 'noindex, nofollow');
        $response->headers->set('Referrer-Policy', 'no-referrer');

        return $response;
    }

    private function client(mixed $session): ?User
    {
        if (!is_array($session) || empty($session['user_id']) || empty($session['token_id'])) {
            return null;
        }

        $linkValid = ClientAccessToken::valid()
            ->whereKey($session['token_id'])
            ->where('user_id', $session['user_id'])
            ->exists();

        // ActiveScope conserve : un client desactive perd l'acces a son espace
        return $linkValid ? User::withoutGlobalScope(CompanyScope::class)->find($session['user_id']) : null;
    }

}
