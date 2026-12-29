<?php

namespace App\Services\Tickets;

use App\Models\Ticket;
use App\Models\TicketActivity;
use App\Models\User;

/**
 * Historique d'un ticket (RG09, paragraphe 14.4) : auteur ou systeme a
 * l'origine de l'action, nature de l'action, date, anciennes et nouvelles
 * valeurs.
 *
 * Les colonnes historiques de ticket_activities (statut, priorite, agent...)
 * sont renseignees comme le faisait TicketObserver, pour que la chronologie
 * native reste lisible ; change_details porte le detail de la modification.
 *
 * Une action sans auteur interne (reception depuis le portail) est attribuee
 * au demandeur, user_id etant obligatoire ; change_details['by'] vaut alors
 * « portal ».
 */
class TicketActivityLogger
{

    const CREATE = 'create';
    const STATUS = 'status';
    const ASSIGN = 'assign';
    const DEPARTMENT = 'department';
    const PRIORITY = 'priority';
    const DUE_DATE = 'due_date';
    const REPLY = 'reply';
    const NOTE = 'note';

    public function log(Ticket $ticket, string $type, ?User $actor, array $changes = [], ?string $content = null): TicketActivity
    {
        $activity = new TicketActivity();
        $activity->ticket_id = $ticket->id;
        $activity->user_id = $actor?->id ?? $ticket->user_id;
        $activity->assigned_to = $ticket->agent_id;
        $activity->channel_id = $ticket->channel_id;
        $activity->group_id = $ticket->group_id;
        $activity->type_id = $ticket->type_id;
        $activity->department_id = $ticket->department_id;
        $activity->status = $ticket->status;
        $activity->priority = $ticket->priority;
        $activity->type = $type;
        $activity->content = $content;
        $activity->change_details = array_merge(['by' => $actor ? 'user' : 'portal'], $changes) ?: null;
        $activity->save();

        return $activity;
    }

}
