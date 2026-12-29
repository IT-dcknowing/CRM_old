<?php

namespace App\Services\Tickets;

use App\Models\ApiClient;
use Illuminate\Support\Str;

/**
 * Cles d'acces a l'API du Portail Clients.
 *
 * Format : tfp_<8 caracteres>_<40 caracteres>, par exemple
 * tfp_k3m9x2qa_Vt4... Les 12 premiers caracteres (prefixe) sont stockes en
 * clair pour retrouver la cle et l'afficher dans les parametres ; la cle
 * entiere n'est jamais stockee, seule son empreinte SHA-256 l'est. Elle
 * n'est donc montree qu'une fois, a sa creation.
 */
class ApiKeyManager
{

    const PREFIX = 'tfp_';

    /** @return array{0: ApiClient, 1: string} Le client d'API et la cle en clair. */
    public function create(string $name, array $allowedIps = [], ?int $companyId = null, ?int $createdBy = null): array
    {
        do {
            $prefix = self::PREFIX . Str::lower(Str::random(8));
        } while (ApiClient::where('key_prefix', $prefix)->exists());

        $key = $prefix . '_' . Str::random(40);

        $client = new ApiClient();
        $client->forceFill([
            'company_id' => $companyId,
            'name' => $name,
            'key_prefix' => $prefix,
            'key_hash' => $this->hash($key),
            'allowed_ips' => $allowedIps ?: null,
            'created_by' => $createdBy,
        ])->save();

        return [$client, $key];
    }

    /** Client d'API correspondant a la cle (revoque ou non), ou null. */
    public function find(?string $key): ?ApiClient
    {
        if (!$key || !preg_match('/^(tfp_[a-z0-9]{8})_[A-Za-z0-9]{40}$/', $key, $parts)) {
            return null;
        }

        $client = ApiClient::where('key_prefix', $parts[1])->first();

        // Comparaison a temps constant de l'empreinte
        return $client && hash_equals($client->key_hash, $this->hash($key)) ? $client : null;
    }

    public function revoke(ApiClient $client): void
    {
        if (!$client->isRevoked()) {
            $client->revoked_at = now();
            $client->save();
        }
    }

    private function hash(string $key): string
    {
        return hash('sha256', $key);
    }

}
