<?php

namespace App\Console\Commands;

use App\Models\Company;
use App\Services\Tickets\ApiKeyManager;
use Illuminate\Console\Command;

/**
 * Cree une cle d'API pour le Portail Clients. La cle n'est affichee qu'une fois.
 */
class TicketApiKeyCreate extends Command
{

    protected $signature = 'tickets:api-key-create
                            {name : Nom de l\'application appelante (ex. "Portail Clients DC-KNOWING")}
                            {--ip=* : Adresse IP ou plage CIDR autorisee (option repetable ; aucune = toutes)}
                            {--company= : Identifiant de l\'entreprise (par defaut : la premiere)}';

    protected $description = 'Cree une cle d\'API pour le Portail Clients (module Tickets)';

    public function handle(ApiKeyManager $keys): int
    {
        $ips = array_values(array_unique(array_filter(array_map('trim', (array) $this->option('ip')))));

        foreach ($ips as $ip) {
            if (!self::isIpOrCidr($ip)) {
                $this->error("Adresse IP ou plage CIDR invalide : {$ip}");

                return self::FAILURE;
            }
        }

        $companyId = $this->option('company') ? (int) $this->option('company') : Company::query()->value('id');

        if (!$companyId || !Company::whereKey($companyId)->exists()) {
            $this->error('Entreprise introuvable.');

            return self::FAILURE;
        }

        [$client, $key] = $keys->create(trim($this->argument('name')), $ips, $companyId);

        $this->info("Cle creee pour « {$client->name} » (prefixe {$client->key_prefix}).");
        $this->line('IP autorisees : ' . ($ips ? implode(', ', $ips) : 'toutes'));
        $this->newLine();
        $this->line('  ' . $key);
        $this->newLine();
        $this->warn('Copiez cette cle maintenant et transmettez-la par un canal sur : elle ne sera plus jamais affichee.');

        return self::SUCCESS;
    }

    public static function isIpOrCidr(string $value): bool
    {
        [$ip, $mask] = array_pad(explode('/', $value, 2), 2, null);

        if (!filter_var($ip, FILTER_VALIDATE_IP)) {
            return false;
        }

        if ($mask === null) {
            return true;
        }

        $max = str_contains($ip, ':') ? 128 : 32;

        return ctype_digit($mask) && (int) $mask <= $max;
    }

}
