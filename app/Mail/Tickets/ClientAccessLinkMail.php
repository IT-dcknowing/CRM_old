<?php

namespace App\Mail\Tickets;

use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;

/**
 * Lien personnel d'acces a l'espace de suivi, envoye a la demande du client
 * (lien perdu ou expire) ou par un collaborateur.
 */
class ClientAccessLinkMail extends Mailable
{

    use Queueable;

    public function __construct(
        public readonly User $client,
        public readonly string $url,
        public readonly int $validDays,
        public readonly string $senderName,
    ) {
    }

    public function build()
    {
        return $this->subject(__('ticket-client.mail.subject', ['name' => $this->senderName]))
            ->markdown('mail.tickets.client-access-link');
    }

}
