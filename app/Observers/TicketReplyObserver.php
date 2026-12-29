<?php

namespace App\Observers;

use App\Helper\Files;
use App\Models\TicketFile;
use App\Models\TicketReply;

/**
 * Intendance des reponses d'un ticket.
 *
 * Module Tickets du Portail Clients (lot 2) : les e-mails et notifications que
 * cet observer envoyait sont retires. Ils partaient au client sans distinguer
 * les evenements communicables (paragraphe 7.3), dependaient de request() et
 * plantaient si ticket_email_settings etait vide. Les reponses sont desormais
 * creees par TicketWorkflowService et TicketIntakeService, qui tracent
 * l'historique et emettent les evenements App\Events\Tickets (e-mails au lot 6).
 */
class TicketReplyObserver
{

    public function created(TicketReply $ticketReply)
    {
        // Date de derniere mise a jour du ticket (listes, espace client).
        $ticketReply->ticket?->touch();
    }

    public function deleting(TicketReply $ticketReply)
    {
        $ticketReply->files()->each(function ($file) {
            Files::deleteFile($file->hashname, 'ticket-files/' . $file->ticket_reply_id);
            $file->delete();
        });

        Files::deleteDirectory(TicketFile::FILE_PATH . '/' . $ticketReply->id);
    }

}
