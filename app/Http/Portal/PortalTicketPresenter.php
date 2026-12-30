<?php

namespace App\Http\Portal;

use App\Enums\TicketStatus;
use App\Models\Ticket;
use App\Models\TicketFile;
use App\Models\TicketReply;

/**
 * Representation d'un ticket renvoyee au portail (TicketData du contrat).
 *
 * Volontairement limitee : reference, statut et dates. Aucune information
 * interne (departement, collaborateur, notes) n'est exposee.
 */
class PortalTicketPresenter
{

    public function present(Ticket $ticket): array
    {
        $status = TicketStatus::tryFrom((string) $ticket->status);

        return [
            'reference' => $ticket->reference,
            'external_id' => $ticket->external_reference,
            'application' => $ticket->application,
            'status' => $ticket->status,
            'status_label' => $status?->label() ?? $ticket->status,
            'received_at' => $ticket->created_at?->toIso8601String(),
            'updated_at' => $ticket->updated_at?->toIso8601String(),
            'attachments_received' => $this->attachmentsReceived($ticket),
        ];
    }

    /** Fichiers joints a la demande initiale (premier message du client). */
    private function attachmentsReceived(Ticket $ticket): int
    {
        $premier = TicketReply::withTrashed()
            ->where('ticket_id', $ticket->id)
            ->where('user_id', $ticket->user_id)
            ->orderBy('id')
            ->value('id');

        return $premier ? TicketFile::where('ticket_reply_id', $premier)->count() : 0;
    }

}
