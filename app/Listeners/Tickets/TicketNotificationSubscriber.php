<?php

namespace App\Listeners\Tickets;

use App\Enums\TicketStatus;
use App\Events\Tickets\TicketAssigned;
use App\Events\Tickets\TicketReceived;
use App\Events\Tickets\TicketRepliedToClient;
use App\Events\Tickets\TicketStatusChanged;
use App\Events\Tickets\TicketTransferred;
use App\Models\TicketNotification;
use App\Services\Tickets\TicketClientNotifier;
use App\Services\Tickets\TicketInternalNotifier;
use Illuminate\Events\Dispatcher;

/**
 * Traduit les evenements du module Tickets en e-mails au client et en
 * notifications internes (paragraphe 9). Les evenements sont emis apres la
 * validation de la transaction : un echec d'envoi n'annule rien (RG18).
 */
class TicketNotificationSubscriber
{

    public function __construct(
        private readonly TicketClientNotifier $client,
        private readonly TicketInternalNotifier $internal,
    ) {
    }

    public function received(TicketReceived $event): void
    {
        if (config('tickets.client_acknowledgment', true)) {
            $this->client->notify($event->ticket, TicketNotification::EVENT_RECEIVED);
        }

        $this->internal->received($event->ticket);
    }

    /**
     * Seuls les changements que l'utilisateur a choisi de communiquer partent
     * au client (case « informer le client »), ou ceux accompagnes d'un message
     * qui lui est adresse. Le passage a « A faire » est une etape interne : il
     * n'est communique que s'il porte un message.
     */
    public function statusChanged(TicketStatusChanged $event): void
    {
        if (!$event->notifyClient && !$event->message) {
            return;
        }

        $clientEvent = match (true) {
            $event->firstTakeover => TicketNotification::EVENT_TAKEN,
            $event->to === TicketStatus::Pending => TicketNotification::EVENT_PENDING,
            $event->to === TicketStatus::Resolved => TicketNotification::EVENT_RESOLVED,
            $event->to === TicketStatus::Closed => TicketNotification::EVENT_CLOSED,
            $event->to === TicketStatus::Todo && !$event->message => null,
            default => TicketNotification::EVENT_STATUS,
        };

        if ($clientEvent) {
            $this->client->notify($event->ticket, $clientEvent, $event->message);
        }
    }

    public function replied(TicketRepliedToClient $event): void
    {
        $this->client->notify($event->ticket, TicketNotification::EVENT_REPLY, $event->reply);
    }

    public function assigned(TicketAssigned $event): void
    {
        $this->internal->assigned($event->ticket, $event->agent, $event->actor);
    }

    public function transferred(TicketTransferred $event): void
    {
        if ($event->toDepartmentId) {
            $this->internal->transferred($event->ticket, $event->actor);
        }
    }

    public function subscribe(Dispatcher $events): array
    {
        return [
            TicketReceived::class => 'received',
            TicketStatusChanged::class => 'statusChanged',
            TicketRepliedToClient::class => 'replied',
            TicketAssigned::class => 'assigned',
            TicketTransferred::class => 'transferred',
        ];
    }

}
