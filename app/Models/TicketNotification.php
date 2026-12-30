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
    const STATUS_SENDING = 'sending';

    // Evenements communiques au client (paragraphe 9.1)
    const EVENT_RECEIVED = 'received';
    const EVENT_TAKEN = 'taken';
    const EVENT_STATUS = 'status';
    const EVENT_PENDING = 'pending';
    const EVENT_REPLY = 'reply';
    const EVENT_RESOLVED = 'resolved';
    const EVENT_CLOSED = 'closed';

    const EVENTS = [
        self::EVENT_RECEIVED, self::EVENT_TAKEN, self::EVENT_STATUS, self::EVENT_PENDING,
        self::EVENT_REPLY, self::EVENT_RESOLVED, self::EVENT_CLOSED,
    ];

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
