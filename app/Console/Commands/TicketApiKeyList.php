<?php

namespace App\Console\Commands;

use App\Models\ApiClient;
use Illuminate\Console\Command;

/**
 * Liste les cles d'API du Portail Clients (jamais la cle elle-meme).
 */
class TicketApiKeyList extends Command
{

    protected $signature = 'tickets:api-key-list';

    protected $description = 'Liste les cles d\'API du Portail Clients (module Tickets)';

    public function handle(): int
    {
        $clients = ApiClient::orderBy('id')->get();

        if ($clients->isEmpty()) {
            $this->info('Aucune cle d\'API.');

            return self::SUCCESS;
        }

        $this->table(
            ['Prefixe', 'Nom', 'IP autorisees', 'Creee le', 'Derniere utilisation', 'Etat'],
            $clients->map(fn (ApiClient $c) => [
                $c->key_prefix,
                $c->name,
                $c->allowed_ips ? implode(', ', $c->allowed_ips) : 'toutes',
                optional($c->created_at)->format('Y-m-d H:i'),
                optional($c->last_used_at)->format('Y-m-d H:i') ?? 'jamais',
                $c->revoked_at ? 'revoquee le ' . $c->revoked_at->format('Y-m-d H:i') : 'active',
            ])->all()
        );

        return self::SUCCESS;
    }

}
