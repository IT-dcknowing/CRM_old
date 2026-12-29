<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Suivi d'un e-mail envoye au client a propos d'un ticket (paragraphe 9.2 du
 * cahier des charges). Un echec n'interrompt jamais le traitement du ticket :
 * la commande planifiee relance les envois dont next_attempt_at est echu.
 *
 * @property int $id
 * @property int $ticket_id
 * @property int|null $ticket_reply_id
 * @property string $event
 * @property string $recipient_email
 * @property string $status
 * @property int $attempts
 * @property \Illuminate\Support\Carbon|null $next_attempt_at
 * @property string|null $last_error
 * @property \Illuminate\Support\Carbon|null $sent_at
 */
class TicketNotification extends BaseModel
{

    const STATUS_PENDING = 'pending';
    const STATUS_SENT = 'sent';
    const STATUS_FAILED = 'failed';
    const STATUS_RETRYING = 'retrying';

    protected $table = 'ticket_notifications';

    protected $casts = [
        'attempts' => 'integer',
        'next_attempt_at' => 'datetime',
        'sent_at' => 'datetime',
    ];

    public function ticket(): BelongsTo
    {
        return $this->belongsTo(Ticket::class);
    }

    public function reply(): BelongsTo
    {
        return $this->belongsTo(TicketReply::class, 'ticket_reply_id');
    }

    /** Envois a (re)tenter maintenant. */
    public function scopeDue(Builder $query): Builder
    {
        return $query->whereIn('status', [self::STATUS_PENDING, self::STATUS_RETRYING])
            ->where(fn ($q) => $q->whereNull('next_attempt_at')->orWhere('next_attempt_at', '<=', now()));
    }

}
