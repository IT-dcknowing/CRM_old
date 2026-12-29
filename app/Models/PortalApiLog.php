<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Journal d'un appel a l'API du Portail Clients. Ne contient ni le corps de la
 * requete ni les pieces jointes, seulement ce qui sert au diagnostic.
 *
 * @property int $id
 * @property int|null $api_client_id
 * @property string $request_id
 * @property string $method
 * @property string $path
 * @property string|null $external_id
 * @property int $http_status
 * @property string|null $error_code
 * @property int|null $ticket_id
 * @property string|null $ip
 * @property int|null $duration_ms
 * @property \Illuminate\Support\Carbon|null $created_at
 */
class PortalApiLog extends BaseModel
{

    const UPDATED_AT = null;

    protected $table = 'portal_api_logs';

    protected $casts = [
        'http_status' => 'integer',
        'duration_ms' => 'integer',
    ];

    public function apiClient(): BelongsTo
    {
        return $this->belongsTo(ApiClient::class);
    }

    public function ticket(): BelongsTo
    {
        return $this->belongsTo(Ticket::class);
    }

}
