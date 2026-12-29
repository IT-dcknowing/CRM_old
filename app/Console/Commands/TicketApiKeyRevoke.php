<?php

namespace App\Console\Commands;

use App\Models\ApiClient;
use App\Services\Tickets\ApiKeyManager;
use Illuminate\Console\Command;

/**
 * Revoque une cle d'API du Portail Clients, designee par son prefixe.
 * La revocation est immediate et definitive : creer une nouvelle cle pour la remplacer.
 */
class TicketApiKeyRevoke extends Command
{

    protected $signature = 'tickets:api-key-revoke {prefix : Prefixe de la cle (ex. tfp_ab12cd34)}';

    protected $description = 'Revoque une cle d\'API du Portail Clients (module Tickets)';

    public function handle(ApiKeyManager $keys): int
    {
        $client = ApiClient::where('key_prefix', trim($this->argument('prefix')))->first();

        if (!$client) {
            $this->error('Aucune cle ne correspond a ce prefixe.');

            return self::FAILURE;
        }

        if ($client->isRevoked()) {
            $this->info("La cle {$client->key_prefix} est deja revoquee.");

            return self::SUCCESS;
        }

        $keys->revoke($client);
        $this->info("Cle {$client->key_prefix} (« {$client->name} ») revoquee.");

        return self::SUCCESS;
    }

}
