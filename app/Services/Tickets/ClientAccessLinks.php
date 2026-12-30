<?php

namespace App\Services\Tickets;

use App\Models\ClientAccessToken;
use App\Models\User;
use Illuminate\Support\Str;

/**
 * Liens personnels d'acces a l'espace de suivi du client (paragraphe 8.4, RG13, RG15).
 *
 * Le jeton (64 caracteres aleatoires) n'existe en clair que dans le lien envoye
 * au client : seule son empreinte sha256 est stockee. Chaque lien expire apres
 * config('tickets.client_link_days') jours et peut etre revoque.
 */
class ClientAccessLinks
{

    const TOKEN_LENGTH = 64;

    /** Cree un lien neuf pour ce client et renvoie son URL. */
    public function issue(User $client): string
    {
        $token = Str::random(self::TOKEN_LENGTH);

        $access = new ClientAccessToken();
        $access->forceFill([
            'user_id' => $client->id,
            'token_hash' => self::hash($token),
            'expires_at' => now()->addDays(max(1, (int) config('tickets.client_link_days', 90))),
        ])->save();

        // Menage : les liens expires depuis plus d'un mois ne servent plus a rien
        ClientAccessToken::where('user_id', $client->id)->where('expires_at', '<', now()->subMonth())->delete();

        return route('ticket-client.access', $token);
    }

    /** Lien valide (ni expire ni revoque) correspondant au jeton, ou null. */
    public function resolve(?string $token): ?ClientAccessToken
    {
        if (!is_string($token) || !preg_match('/^[A-Za-z0-9]{' . self::TOKEN_LENGTH . '}$/', $token)) {
            return null;
        }

        return ClientAccessToken::valid()->where('token_hash', self::hash($token))->first();
    }

    /** Revoque tous les liens encore valides du client ; renvoie leur nombre. */
    public function revokeAll(User $client): int
    {
        return ClientAccessToken::valid()->where('user_id', $client->id)->update(['revoked_at' => now()]);
    }

    public static function hash(string $token): string
    {
        return hash('sha256', $token);
    }

}
