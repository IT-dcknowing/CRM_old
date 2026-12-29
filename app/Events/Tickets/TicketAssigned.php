<?php

namespace App\Events\Tickets;

use App\Models\Ticket;
use App\Models\User;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * Un ticket a ete attribue a un collaborateur (ou desattribue : $agent null).
 * Declenche (lot 6) la notification interne du collaborateur.
 */
class TicketAssigned
{

    use Dispatchable, SerializesModels;

    public function __construct(public Ticket $ticket, public ?User $agent, public ?User $previousAgent, public User $actor)
    {
    }

}
