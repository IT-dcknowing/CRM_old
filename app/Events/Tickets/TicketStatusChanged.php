<?php

namespace App\Events\Tickets;

use App\Enums\TicketStatus;
use App\Models\Ticket;
use App\Models\TicketReply;
use App\Models\User;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * Le statut d'un ticket a change.
 *
 * $notifyClient : l'utilisateur a choisi d'informer le client. Seuls certains
 * changements sont communicables (paragraphe 7.3) ; le lot 6 decide de l'e-mail
 * a partir de $to et de $firstTakeover.
 */
class TicketStatusChanged
{

    use Dispatchable, SerializesModels;

    public function __construct(
        public Ticket $ticket,
        public TicketStatus $from,
        public TicketStatus $to,
        public User $actor,
        public bool $notifyClient,
        public bool $firstTakeover = false,
        public ?TicketReply $message = null,
    ) {
    }

}
