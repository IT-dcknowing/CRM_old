<?php

namespace App\Events\Tickets;

use App\Models\Ticket;
use App\Models\TicketReply;
use App\Models\User;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * Une reponse destinee au client a ete enregistree (RG11). Declenche (lot 6)
 * l'e-mail au client ; la reponse est deja visible dans son espace.
 */
class TicketRepliedToClient
{

    use Dispatchable, SerializesModels;

    public function __construct(public Ticket $ticket, public TicketReply $reply, public User $actor)
    {
    }

}
