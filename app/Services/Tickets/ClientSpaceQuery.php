<?php

namespace App\Services\Tickets;

use App\Enums\TicketStatus;
use App\Models\Ticket;
use App\Models\TicketActivity;
use App\Models\TicketFile;
use App\Models\TicketReply;
use App\Models\User;
use App\Scopes\CompanyScope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Donnees de l'espace de suivi du client (paragraphe 8, RG10, RG11, RG14).
 *
 * Toute lecture de l'espace client passe par cette classe. Elle ne charge que
 * ce qui est destine au client :
 * - ses propres tickets (user_id), jamais ceux d'un autre client ;
 * - les messages de type « reply », jamais les notes internes ;
 * - les fichiers marques visible_to_client, attaches a ces messages ;
 * - un historique public : reception, changements de statut, reponses.
 *
 * Le filtre d'entreprise (CompanyScope) est leve car aucun utilisateur interne
 * n'est connecte ; le cloisonnement repose sur user_id, explicite partout.
 */
class ClientSpaceQuery
{

    /** Evenements de l'historique montres au client. */
    const PUBLIC_EVENTS = [TicketActivityLogger::CREATE, TicketActivityLogger::STATUS, TicketActivityLogger::REPLY];

    public function tickets(User $client): Builder
    {
        return Ticket::withoutGlobalScope(CompanyScope::class)
            ->where('user_id', $client->id)
            ->whereNotNull('reference');
    }

    public function find(User $client, string $reference): ?Ticket
    {
        return $this->tickets($client)->where('reference', $reference)->first();
    }

    /** @return array{total: int, active: int, done: int} */
    public function counts(User $client): array
    {
        $statuses = $this->tickets($client)->pluck('status');
        $active = $statuses->filter(fn ($s) => in_array($s, TicketStatus::activeValues(), true))->count();

        return ['total' => $statuses->count(), 'active' => $active, 'done' => $statuses->count() - $active];
    }

    /** Messages visibles par le client, du plus ancien au plus recent. */
    public function replies(Ticket $ticket): Collection
    {
        return TicketReply::where('ticket_id', $ticket->id)
            ->where('type', 'reply')
            ->with(['files' => fn ($q) => $q->where('visible_to_client', true), 'user:id,name'])
            ->orderBy('id')
            ->get();
    }

    /** Documents mis a disposition du client, tous tickets confondus. */
    public function documents(User $client, int $limit = 20): Collection
    {
        return TicketFile::query()
            ->select('ticket_files.*', 'tickets.reference as ticket_reference', 'tickets.subject as ticket_subject')
            ->join('ticket_replies', 'ticket_replies.id', '=', 'ticket_files.ticket_reply_id')
            ->join('tickets', 'tickets.id', '=', 'ticket_replies.ticket_id')
            ->where('ticket_files.visible_to_client', true)
            ->where('ticket_replies.type', 'reply')
            ->whereNull('ticket_replies.deleted_at')
            ->where('tickets.user_id', $client->id)
            ->whereNotNull('tickets.reference')
            ->whereNull('tickets.deleted_at')
            ->latest('ticket_files.id')
            ->limit($limit)
            ->get();
    }

    /** Fichier telechargeable par ce client, ou null (meme regles que documents()). */
    public function file(User $client, int $fileId): ?TicketFile
    {
        return TicketFile::query()
            ->select('ticket_files.*')
            ->join('ticket_replies', 'ticket_replies.id', '=', 'ticket_files.ticket_reply_id')
            ->join('tickets', 'tickets.id', '=', 'ticket_replies.ticket_id')
            ->where('ticket_files.id', $fileId)
            ->where('ticket_files.visible_to_client', true)
            ->where('ticket_replies.type', 'reply')
            ->whereNull('ticket_replies.deleted_at')
            ->where('tickets.user_id', $client->id)
            ->whereNotNull('tickets.reference')
            ->whereNull('tickets.deleted_at')
            ->first();
    }

    /**
     * Historique public d'un ou plusieurs tickets, du plus recent au plus ancien.
     *
     * @param int[] $ticketIds
     * @return Collection<int, array{ticket_id: int, text: string, at: \Illuminate\Support\Carbon}>
     */
    public function history(array $ticketIds, ?int $limit = null): Collection
    {
        if (!$ticketIds) {
            return collect();
        }

        return TicketActivity::withoutEagerLoads()
            ->whereIn('ticket_id', $ticketIds)
            ->whereIn('type', self::PUBLIC_EVENTS)
            ->orderByDesc('id')
            ->when($limit, fn ($q) => $q->limit($limit))
            ->get(['id', 'ticket_id', 'type', 'change_details', 'created_at'])
            ->map(fn (TicketActivity $a) => ['ticket_id' => (int) $a->ticket_id, 'text' => $this->text($a), 'at' => $a->created_at])
            ->filter(fn ($item) => $item['text'] !== null)
            ->values();
    }

    private function text(TicketActivity $activity): ?string
    {
        $details = (array) $activity->change_details;

        return match ($activity->type) {
            TicketActivityLogger::CREATE => __('ticket-client.history.created'),
            TicketActivityLogger::REPLY => __('ticket-client.history.reply'),
            TicketActivityLogger::STATUS => ($to = TicketStatus::tryFrom((string) ($details['to'] ?? '')))
                ? __('ticket-client.history.status', ['status' => $to->clientLabel()])
                : null,
            default => null,
        };
    }

}
