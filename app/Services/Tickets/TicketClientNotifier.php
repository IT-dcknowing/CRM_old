<?php

namespace App\Services\Tickets;

use App\Mail\Tickets\TicketClientMail;
use App\Models\Company;
use App\Models\Ticket;
use App\Models\TicketNotification;
use App\Models\TicketReply;
use App\Scopes\CompanyScope;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Throwable;

/**
 * E-mails envoyes au client a propos de ses tickets (paragraphe 9, RG18).
 *
 * Chaque e-mail est d'abord enregistre « en attente » dans ticket_notifications,
 * puis envoye apres la reponse HTTP : ni la lenteur ni la panne du serveur de
 * messagerie ne ralentissent ou n'annulent le traitement du ticket. Un echec
 * programme une nouvelle tentative (5 min, 15 min, 1 h, 6 h, 24 h), reprise par
 * la commande tickets:retry-notifications, puis l'envoi est abandonne.
 *
 * Chaque e-mail porte un lien neuf vers l'espace de suivi du client.
 */
class TicketClientNotifier
{

    /** Delai avant chaque nouvelle tentative, en minutes. */
    const RETRY_DELAYS = [5, 15, 60, 360, 1440];

    /** Un envoi reste « en cours » au plus ce nombre de minutes (processus interrompu). */
    const SENDING_TIMEOUT = 15;

    /** @var int[] Envois a faire apres la reponse */
    private array $queue = [];

    private bool $flushScheduled = false;

    public function __construct(private readonly ClientAccessLinks $links)
    {
    }

    /**
     * Enregistre un e-mail pour le client et programme son envoi apres la reponse.
     * Ne leve jamais d'exception : la notification ne doit pas bloquer le ticket.
     */
    public function notify(Ticket $ticket, string $event, ?TicketReply $reply = null): ?TicketNotification
    {
        try {
            $email = $this->recipient($ticket);

            if (!$email) {
                return null;
            }

            $notification = new TicketNotification();
            $notification->forceFill([
                'ticket_id' => $ticket->id,
                'ticket_reply_id' => $reply?->id,
                'event' => $event,
                'recipient_email' => $email,
                'status' => TicketNotification::STATUS_PENDING,
            ])->save();

            $this->later($notification);

            return $notification;
        } catch (Throwable $e) {
            report($e);

            return null;
        }
    }

    /** Programme l'envoi apres la reponse HTTP (ou en fin de commande). */
    public function later(TicketNotification $notification): void
    {
        $this->queue[] = $notification->id;

        if (!$this->flushScheduled) {
            $this->flushScheduled = true;
            app()->terminating(fn () => $this->flush());
        }
    }

    /** Envoie les e-mails programmes pendant la requete. */
    public function flush(): void
    {
        $ids = $this->queue;
        $this->queue = [];
        $this->flushScheduled = false;

        foreach ($ids as $id) {
            $this->deliver($id);
        }
    }

    /**
     * Tente l'envoi d'un e-mail enregistre. Renvoie true s'il est parti.
     * La ligne est reservee avant l'envoi : deux processus (fin de requete et
     * commande planifiee) ne peuvent pas envoyer le meme e-mail.
     */
    public function deliver(int $notificationId): bool
    {
        $claimed = TicketNotification::whereKey($notificationId)
            ->where(fn ($q) => $q->whereIn('status', [TicketNotification::STATUS_PENDING, TicketNotification::STATUS_RETRYING])
                ->orWhere(fn ($q) => $q->where('status', TicketNotification::STATUS_SENDING)
                    ->where('updated_at', '<', now()->subMinutes(self::SENDING_TIMEOUT))))
            ->update(['status' => TicketNotification::STATUS_SENDING, 'updated_at' => now()]);

        if (!$claimed) {
            return false;
        }

        $notification = TicketNotification::findOrFail($notificationId);
        $notification->attempts++;

        try {
            $ticket = Ticket::withoutGlobalScope(CompanyScope::class)->findOrFail($notification->ticket_id);
            $reply = $notification->ticket_reply_id
                ? TicketReply::with(['files' => fn ($q) => $q->where('visible_to_client', true)])->find($notification->ticket_reply_id)
                : null;

            Mail::to($notification->recipient_email)->send($this->mail($ticket, $notification->event, $reply));

            $notification->forceFill([
                'status' => TicketNotification::STATUS_SENT,
                'sent_at' => now(),
                'next_attempt_at' => null,
                'last_error' => null,
            ])->save();

            return true;
        } catch (Throwable $e) {
            report($e);
            $delay = self::RETRY_DELAYS[$notification->attempts - 1] ?? null;

            $notification->forceFill([
                'status' => $delay ? TicketNotification::STATUS_RETRYING : TicketNotification::STATUS_FAILED,
                'next_attempt_at' => $delay ? now()->addMinutes($delay) : null,
                'last_error' => Str::limit($e->getMessage(), 1000),
            ])->save();

            return false;
        }
    }

    /** Relance les envois echus ; renvoie [envoyes, echoues]. */
    public function retryDue(int $limit = 50): array
    {
        $ids = TicketNotification::query()
            ->where(fn ($q) => $q->due())
            ->orWhere(fn ($q) => $q->where('status', TicketNotification::STATUS_SENDING)
                ->where('updated_at', '<', now()->subMinutes(self::SENDING_TIMEOUT)))
            ->orderBy('id')
            ->limit($limit)
            ->pluck('id');

        $sent = 0;

        foreach ($ids as $id) {
            $sent += $this->deliver($id) ? 1 : 0;
        }

        return [$sent, $ids->count() - $sent];
    }

    /** Renvoi manuel depuis la fiche ticket : nouvelle serie de tentatives, envoi immediat. */
    public function resend(TicketNotification $notification): bool
    {
        DB::table('ticket_notifications')->where('id', $notification->id)->update([
            'status' => TicketNotification::STATUS_PENDING,
            'attempts' => 0,
            'next_attempt_at' => null,
            'updated_at' => now(),
        ]);

        return $this->deliver($notification->id);
    }

    public function mail(Ticket $ticket, string $event, ?TicketReply $reply = null): TicketClientMail
    {
        $client = $ticket->requester;
        $company = $ticket->company_id ? Company::find($ticket->company_id) : null;

        return new TicketClientMail(
            $ticket,
            $event,
            $reply,
            $client ? $this->links->issue($client) : null,
            $ticket->requester_name ?: $client?->name,
            $company?->company_name ?? global_setting()->global_app_name,
        );
    }

    private function recipient(Ticket $ticket): ?string
    {
        $email = $ticket->requester_email ?: $ticket->requester?->email;

        return $email && filter_var($email, FILTER_VALIDATE_EMAIL) ? $email : null;
    }

}
