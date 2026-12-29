<?php

namespace App\Events\Tickets;

use App\Models\Ticket;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * Un ticket vient d'etre cree a partir d'une demande du portail.
 * Declenche (lot 6) l'accuse de reception au client et la notification
 * interne du departement, ou des utilisateurs qui voient tout si le ticket
 * est « a orienter ».
 *
 * Emis apres la validation de la transaction : un echec d'envoi ne peut pas
 * annuler la creation du ticket (RG18).
 */
class TicketReceived
{

    use Dispatchable, SerializesModels;

    /** @param string[] $warnings Avertissements de la reception (doublon potentiel...). */
    public function __construct(public Ticket $ticket, public array $warnings = [])
    {
    }

}
