<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Application autorisee a appeler l'API du module Tickets (le Portail Clients).
 *
 * La cle n'est jamais stockee : seulement son prefixe, qui permet de la
 * retrouver, et son empreinte sha256. Pas de HasCompany : la cle est
 * verifiee avant qu'un contexte d'entreprise n'existe.
 *
 * @property int $id
 * @property int|null $company_id
 * @property string $name
 * @property string $key_prefix
 * @property string $key_hash
 * @property array|null $allowed_ips
 * @property \Illuminate\Support\Carbon|null $last_used_at
 * @property \Illuminate\Support\Carbon|null $revoked_at
 * @property int|null $created_by
 */
class ApiClient extends BaseModel
{

    protected $table = 'api_clients';

    protected $hidden = ['key_hash'];

    protected $casts = [
        'allowed_ips' => 'array',
        'last_used_at' => 'datetime',
        'revoked_at' => 'datetime',
    ];

    public function tickets(): HasMany
    {
        return $this->hasMany(Ticket::class, 'api_client_id');
    }

    public function isRevoked(): bool
    {
        return !is_null($this->revoked_at);
    }

}
