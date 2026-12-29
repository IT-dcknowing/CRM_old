<?php

namespace App\Models;

use App\Traits\HasCompany;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Service que le Portail Clients peut demander (abonnement a une application,
 * expertise comptable...), et departement qui traite ce type de demande.
 *
 * Un service sans departement place le ticket dans la file « a orienter ».
 * A ne pas confondre avec les classes de App\Services\Tickets.
 *
 * @property int $id
 * @property int|null $company_id
 * @property string $code
 * @property string $label
 * @property int|null $department_id
 * @property bool $is_active
 * @property int $position
 * @property-read \App\Models\Team|null $department
 */
class TicketService extends BaseModel
{

    use HasCompany;

    protected $table = 'ticket_services';

    protected $casts = [
        'is_active' => 'boolean',
        'position' => 'integer',
    ];

    public function department(): BelongsTo
    {
        return $this->belongsTo(Team::class, 'department_id');
    }

    public function tickets(): HasMany
    {
        return $this->hasMany(Ticket::class, 'service_id');
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true)->orderBy('position')->orderBy('label');
    }

}
