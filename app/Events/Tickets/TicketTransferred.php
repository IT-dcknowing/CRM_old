<?php

namespace App\Events\Tickets;

use App\Models\Ticket;
use App\Models\User;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * Un ticket a change de departement. Declenche (lot 6) la notification des
 * collaborateurs du nouveau departement.
 */
class TicketTransferred
{

    use Dispatchable, SerializesModels;

    public function __construct(public Ticket $ticket, public ?int $fromDepartmentId, public ?int $toDepartmentId, public User $actor)
    {
    }

}
