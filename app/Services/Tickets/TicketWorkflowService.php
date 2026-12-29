<?php

namespace App\Services\Tickets;

use App\Enums\TicketPriority;
use App\Enums\TicketStatus;
use App\Events\Tickets\TicketAssigned;
use App\Events\Tickets\TicketRepliedToClient;
use App\Events\Tickets\TicketStatusChanged;
use App\Events\Tickets\TicketTransferred;
use App\Models\Team;
use App\Models\Ticket;
use App\Models\TicketFile;
use App\Models\TicketReply;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Actions des collaborateurs sur un ticket.
 *
 * Chaque action :
 * 1. verifie les droits (TicketAccess) et les regles metier, et leve une
 *    TicketActionException en cas de refus ;
 * 2. modifie le ticket dans une transaction ;
 * 3. trace la modification dans l'historique, avec anciennes et nouvelles
 *    valeurs (RG09) ;
 * 4. emet un evenement apres validation de la transaction. Les e-mails et
 *    notifications (lot 6) en dependent : un echec d'envoi ne peut pas
 *    annuler l'action.
 *
 * Un appel qui ne change rien (meme statut, meme collaborateur...) ne fait
 * rien et n'emet aucun evenement.
 */
class TicketWorkflowService
{

    public function __construct(
        private readonly TicketAccess $access,
        private readonly TicketActivityLogger $logger,
        private readonly TicketAttachmentStore $attachments,
    ) {
    }

    /**
     * Change le statut. $message, s'il est fourni, est envoye au client comme
     * reponse (par exemple la demande de complement d'un passage « en attente
     * du client ») et demande donc le droit de repondre au client.
     */
    public function changeStatus(Ticket $ticket, TicketStatus|string $to, User $actor, ?string $message = null, bool $notifyClient = true): Ticket
    {
        $to = $to instanceof TicketStatus ? $to : TicketStatus::from($to);
        $from = TicketStatus::from($ticket->status);

        if ($from === $to) {
            return $ticket;
        }

        $reopening = $from->isReopeningTo($to);
        $allowed = $reopening ? $this->access->canReopen($actor, $ticket) : $this->access->canTreat($actor, $ticket);

        if (!$allowed) {
            throw TicketActionException::forbidden($reopening
                ? "Vous n'êtes pas autorisé à rouvrir ce ticket."
                : "Vous n'êtes pas autorisé à modifier le statut de ce ticket.");
        }

        if (!$from->canTransitionTo($to)) {
            throw new TicketActionException(
                TicketActionException::INVALID_TRANSITION,
                sprintf('Un ticket « %s » ne peut pas passer à « %s ».', $from->label(), $to->label())
            );
        }

        $hasMessage = $message !== null && $this->isNotEmpty($message);

        if ($hasMessage && !$this->access->canReplyToClient($actor, $ticket)) {
            throw TicketActionException::forbidden("Vous n'êtes pas autorisé à écrire au client.");
        }

        $firstTakeover = $to === TicketStatus::InProgress && is_null($ticket->taken_at);

        return DB::transaction(function () use ($ticket, $from, $to, $actor, $message, $hasMessage, $notifyClient, $reopening, $firstTakeover) {
            if ($firstTakeover) {
                $ticket->taken_at = now();
            }

            if ($to === TicketStatus::Resolved) {
                $ticket->resolved_at = now();
            }

            if ($to === TicketStatus::Closed) {
                $ticket->close_date = now()->toDateString();
            }

            if ($reopening) {
                $ticket->resolved_at = null;
                $ticket->close_date = null;
            }

            $ticket->status = $to->value;
            $ticket->last_updated_by = $actor->id;
            $ticket->save();

            $reply = $hasMessage ? $this->createReply($ticket, $actor, $message, 'reply') : null;

            $this->logger->log($ticket, TicketActivityLogger::STATUS, $actor, [
                'from' => $from->value,
                'to' => $to->value,
                'reopened' => $reopening,
                'notify_client' => $notifyClient,
            ]);

            $this->afterCommit(new TicketStatusChanged($ticket, $from, $to, $actor, $notifyClient, $firstTakeover, $reply));

            return $ticket;
        });
    }

    /**
     * « Prendre en charge » : le collaborateur s'attribue le ticket, qui passe
     * « en cours » s'il etait ouvert ou a faire.
     */
    public function takeCharge(Ticket $ticket, User $actor): Ticket
    {
        if (!$this->access->canTreat($actor, $ticket)) {
            throw TicketActionException::forbidden();
        }

        return DB::transaction(function () use ($ticket, $actor) {
            $this->assignAgent($ticket, $actor, $actor);

            if (in_array($ticket->status, [TicketStatus::Open->value, TicketStatus::Todo->value], true)) {
                $this->changeStatus($ticket, TicketStatus::InProgress, $actor);
            }

            return $ticket;
        });
    }

    /**
     * Attribue le ticket a un collaborateur du departement, ou le desattribue
     * ($agent null). Un ticket « a orienter » prend le departement du
     * collaborateur choisi.
     */
    public function assignAgent(Ticket $ticket, ?User $agent, User $actor): Ticket
    {
        if (!$this->access->canTreat($actor, $ticket)) {
            throw TicketActionException::forbidden();
        }

        $previousId = $ticket->agent_id ? (int) $ticket->agent_id : null;

        if ($previousId === ($agent?->id)) {
            return $ticket;
        }

        $newDepartment = null;

        if ($agent) {
            if ($ticket->department_id) {
                if (!$this->access->isActiveMemberOf($agent->id, (int) $ticket->department_id)) {
                    throw new TicketActionException(
                        TicketActionException::AGENT_NOT_IN_DEPARTMENT,
                        'Ce collaborateur ne fait pas partie du département chargé du ticket.'
                    );
                }
            }
            else {
                $newDepartment = $this->access->departmentOf($agent);

                if (!$newDepartment) {
                    throw new TicketActionException(
                        TicketActionException::AGENT_WITHOUT_DEPARTMENT,
                        "Ce collaborateur n'est rattaché à aucun département."
                    );
                }
            }
        }

        return DB::transaction(function () use ($ticket, $agent, $actor, $previousId, $newDepartment) {
            if ($newDepartment) {
                $ticket->department_id = $newDepartment;
            }

            $ticket->agent_id = $agent?->id;
            $ticket->last_updated_by = $actor->id;
            $ticket->save();

            $this->logger->log($ticket, TicketActivityLogger::ASSIGN, $actor, array_filter([
                'from' => $previousId,
                'to' => $agent?->id,
                'department_set' => $newDepartment,
            ], fn ($v) => !is_null($v)));

            $previous = $previousId ? User::withoutGlobalScopes()->find($previousId) : null;
            $this->afterCommit(new TicketAssigned($ticket, $agent, $previous, $actor));

            if ($newDepartment) {
                $this->afterCommit(new TicketTransferred($ticket, null, $newDepartment, $actor));
            }

            return $ticket;
        });
    }

    /**
     * Transfere le ticket vers un autre departement ($departmentId null : le
     * remet « a orienter »). Le collaborateur attribue est retire s'il
     * n'appartient pas au nouveau departement.
     */
    public function transferDepartment(Ticket $ticket, ?int $departmentId, User $actor, ?string $reason = null): Ticket
    {
        if (!$this->access->canTreat($actor, $ticket)) {
            throw TicketActionException::forbidden();
        }

        $fromId = $ticket->department_id ? (int) $ticket->department_id : null;

        if ($fromId === $departmentId) {
            return $ticket;
        }

        if ($departmentId && !Team::withoutGlobalScopes()->whereKey($departmentId)->exists()) {
            throw new TicketActionException(TicketActionException::UNKNOWN_DEPARTMENT, 'Ce département n\'existe pas.');
        }

        return DB::transaction(function () use ($ticket, $departmentId, $actor, $reason, $fromId) {
            $removedAgent = null;

            if ($ticket->agent_id && (!$departmentId || !$this->access->isActiveMemberOf((int) $ticket->agent_id, $departmentId))) {
                $removedAgent = (int) $ticket->agent_id;
                $ticket->agent_id = null;
            }

            $ticket->department_id = $departmentId;
            $ticket->last_updated_by = $actor->id;
            $ticket->save();

            $this->logger->log($ticket, TicketActivityLogger::DEPARTMENT, $actor, array_filter([
                'from' => $fromId,
                'to' => $departmentId,
                'agent_removed' => $removedAgent,
                'reason' => $reason !== null && trim($reason) !== '' ? trim($reason) : null,
            ], fn ($v) => !is_null($v)), $reason);

            $this->afterCommit(new TicketTransferred($ticket, $fromId, $departmentId, $actor));

            return $ticket;
        });
    }

    public function changePriority(Ticket $ticket, TicketPriority|string $priority, User $actor): Ticket
    {
        $priority = $priority instanceof TicketPriority ? $priority : TicketPriority::from($priority);

        if (!$this->access->canTreat($actor, $ticket)) {
            throw TicketActionException::forbidden();
        }

        if ($ticket->priority === $priority->value) {
            return $ticket;
        }

        return DB::transaction(function () use ($ticket, $priority, $actor) {
            $from = $ticket->priority;
            $ticket->priority = $priority->value;
            $ticket->last_updated_by = $actor->id;
            $ticket->save();

            $this->logger->log($ticket, TicketActivityLogger::PRIORITY, $actor, ['from' => $from, 'to' => $priority->value]);

            return $ticket;
        });
    }

    public function setDueDate(Ticket $ticket, Carbon|string|null $dueDate, User $actor): Ticket
    {
        if (!$this->access->canTreat($actor, $ticket)) {
            throw TicketActionException::forbidden();
        }

        $new = $dueDate ? Carbon::parse($dueDate)->toDateString() : null;
        $old = $ticket->due_date?->toDateString();

        if ($new === $old) {
            return $ticket;
        }

        return DB::transaction(function () use ($ticket, $new, $old, $actor) {
            $ticket->due_date = $new;
            $ticket->last_updated_by = $actor->id;
            $ticket->save();

            $this->logger->log($ticket, TicketActivityLogger::DUE_DATE, $actor, ['from' => $old, 'to' => $new]);

            return $ticket;
        });
    }

    /**
     * Note interne : jamais visible par le client (RG10), ni dans son espace
     * ni par e-mail. Ses fichiers ne lui sont pas non plus accessibles.
     *
     * @param UploadedFile[] $files
     */
    public function addNote(Ticket $ticket, User $actor, string $message, array $files = []): TicketReply
    {
        if (!$this->access->canTreat($actor, $ticket)) {
            throw TicketActionException::forbidden();
        }

        $this->assertNotEmpty($message, $files);

        return DB::transaction(function () use ($ticket, $actor, $message, $files) {
            $reply = $this->createReply($ticket, $actor, $message, 'note');

            foreach ($files as $file) {
                $this->attachments->storeUploaded($reply, $file, $actor->id, false);
            }

            $this->logger->log($ticket, TicketActivityLogger::NOTE, $actor, ['reply_id' => $reply->id]);

            return $reply;
        });
    }

    /**
     * Reponse au client : visible dans son espace et envoyee par e-mail
     * (RG11). Les fichiers joints lui sont mis a disposition.
     *
     * @param UploadedFile[] $files
     */
    public function replyToClient(Ticket $ticket, User $actor, string $message, array $files = []): TicketReply
    {
        if (!$this->access->canReplyToClient($actor, $ticket)) {
            throw TicketActionException::forbidden("Vous n'êtes pas autorisé à écrire au client.");
        }

        $this->assertNotEmpty($message, $files);

        return DB::transaction(function () use ($ticket, $actor, $message, $files) {
            $reply = $this->createReply($ticket, $actor, $message, 'reply');

            foreach ($files as $file) {
                $this->attachments->storeUploaded($reply, $file, $actor->id, true);
            }

            $this->logger->log($ticket, TicketActivityLogger::REPLY, $actor, ['reply_id' => $reply->id]);

            $this->afterCommit(new TicketRepliedToClient($ticket, $reply, $actor));

            return $reply;
        });
    }

    /**
     * Met un document a disposition du client, ou le lui retire. Un fichier
     * d'une note interne ne peut pas etre rendu visible : la note elle-meme
     * reste confidentielle.
     */
    public function setFileVisibility(TicketFile $file, bool $visible, User $actor): TicketFile
    {
        $reply = TicketReply::withTrashed()->findOrFail($file->ticket_reply_id);
        $ticket = Ticket::withoutGlobalScopes()->findOrFail($reply->ticket_id);

        if (!$this->access->canTreat($actor, $ticket) || ($visible && $reply->type === 'note')) {
            throw TicketActionException::forbidden();
        }

        if ($file->visible_to_client !== $visible) {
            $file->visible_to_client = $visible;
            $file->save();
        }

        return $file;
    }

    private function createReply(Ticket $ticket, User $actor, string $message, string $type): TicketReply
    {
        $reply = new TicketReply();
        $reply->ticket_id = $ticket->id;
        $reply->user_id = $actor->id;
        $reply->message = $message;
        $reply->type = $type;
        $reply->save();

        return $reply;
    }

    private function isNotEmpty(string $message): bool
    {
        return trim(html_entity_decode(strip_tags($message))) !== '';
    }

    private function assertNotEmpty(string $message, array $files): void
    {
        if (!$this->isNotEmpty($message) && empty($files)) {
            throw new TicketActionException(TicketActionException::EMPTY_MESSAGE, 'Le message est vide.');
        }
    }

    /** Emet l'evenement apres validation de la transaction en cours (immediatement s'il n'y en a pas). */
    private function afterCommit(object $event): void
    {
        DB::afterCommit(fn () => event($event));
    }

}
