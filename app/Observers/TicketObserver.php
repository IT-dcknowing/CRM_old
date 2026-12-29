<?php

namespace App\Observers;

use App\Models\Notification;
use App\Models\Ticket;
use App\Models\UniversalSearch;
use App\Services\Tickets\TicketReferenceGenerator;
use App\Traits\EmployeeActivityTrait;

/**
 * Intendance des tickets : entreprise, auteur, numerotation, nettoyage.
 *
 * Module Tickets du Portail Clients (lot 2) : la logique metier qui vivait ici
 * a ete deplacee dans App\Services\Tickets, ou elle est explicite et testee :
 * - historique (TicketActivityLogger, avec anciennes et nouvelles valeurs) ;
 * - notifications et e-mails (evenements App\Events\Tickets, lot 6) ;
 * - date de cloture (TicketWorkflowService).
 * La repartition automatique entre agents (round-robin par groupe) est
 * retiree : les tickets sont orientes par departement.
 *
 * L'ancienne version dependait de request(), user() et company() : elle ne
 * fonctionnait pas pour un ticket recu par l'API, sans utilisateur connecte
 * ni entreprise en session, et ecrasait le numero du ticket par max()+1.
 */
class TicketObserver
{

    use EmployeeActivityTrait;

    public function saving(Ticket $ticket)
    {
        // L'auteur de la modification est fixe par le service qui la fait ;
        // a defaut, c'est l'utilisateur connecte.
        if (!$ticket->isDirty('last_updated_by') && user()) {
            $ticket->last_updated_by = user()->id;
        }
    }

    public function creating(Ticket $model)
    {
        if (!$model->company_id && company()) {
            $model->company_id = company()->id;
        }

        if (!$model->added_by) {
            $model->added_by = user()?->id ?? $model->user_id;
        }

        if (!$model->reference || !$model->ticket_number) {
            $numbers = app(TicketReferenceGenerator::class)->next();
            $model->ticket_number = $model->ticket_number ?: $numbers['ticket_number'];
            $model->reference = $model->reference ?: $numbers['reference'];
        }
    }

    public function created(Ticket $model)
    {
        if (!isRunningInConsoleOrSeeding() && user()) {
            self::createEmployeeActivity(user()->id, 'ticket-created', $model->id, 'ticket');
        }
    }

    public function updated(Ticket $ticket)
    {
        if (!isRunningInConsoleOrSeeding() && user()) {
            self::createEmployeeActivity(user()->id, 'ticket-updated', $ticket->id, 'ticket');
        }
    }

    public function deleting(Ticket $ticket)
    {
        UniversalSearch::where('searchable_id', $ticket->id)->where('module_type', 'ticket')->delete();

        $notifyData = ['App\Notifications\NewTicket', 'App\Notifications\NewTicketReply', 'App\Notifications\NewTicketRequester', 'App\Notifications\TicketAgent'];

        Notification::deleteNotification($notifyData, $ticket->id);

        $ticket->reply()->each(function ($reply) {
            $reply->delete();
        });
    }

    public function deleted(Ticket $ticket)
    {
        if (user()) {
            self::createEmployeeActivity(user()->id, 'ticket-deleted');
        }
    }

}
