<?php

namespace App\Mail\Tickets;

use App\Enums\TicketStatus;
use App\Models\Ticket;
use App\Models\TicketReply;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;

/**
 * E-mail au client a une etape de son ticket (paragraphe 9.1) : reception,
 * prise en charge, evolution, attente de retour, reponse, resultat, cloture.
 * Contient toujours la reference du ticket et le lien vers l'espace de suivi.
 */
class TicketClientMail extends Mailable
{

    use Queueable;

    public function __construct(
        public readonly Ticket $ticket,
        public readonly string $event,
        public readonly ?TicketReply $reply,
        public readonly ?string $trackingUrl,
        public readonly ?string $clientName,
        public readonly string $senderName,
    ) {
    }

    public function build()
    {
        return $this->subject(__('ticket-client.notifications.' . $this->event . '.subject', [
            'reference' => $this->ticket->reference,
            'subject' => $this->ticket->subject,
        ]))->markdown('mail.tickets.client-notification', [
            'status' => TicketStatus::tryFrom((string) $this->ticket->status),
            'files' => $this->reply?->files ?? collect(),
        ]);
    }

}
