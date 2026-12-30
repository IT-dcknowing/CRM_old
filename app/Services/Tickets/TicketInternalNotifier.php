<?php

namespace App\Services\Tickets;

use App\Models\Ticket;
use App\Models\User;
use App\Notifications\NewTicket;
use App\Notifications\TicketAgent;
use App\Scopes\ActiveScope;
use App\Scopes\CompanyScope;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Notification;
use Throwable;

/**
 * Notifications internes du module (cloche, et e-mail ou push selon les
 * reglages « Nouveau ticket » de l'entreprise), via les notifications natives
 * NewTicket et TicketAgent.
 *
 * - Nouveau ticket : les membres du departement qui peuvent le voir ; s'il est
 *   « a orienter » ou si le departement n'a aucun membre actif : l'admin et
 *   les utilisateurs qui voient tous les tickets (Direction).
 * - Transfert : les membres du nouveau departement.
 * - Attribution : le collaborateur attribue.
 * L'auteur de l'action n'est jamais prevenu de son propre geste.
 */
class TicketInternalNotifier
{

    public function __construct(private readonly TicketAccess $access)
    {
    }

    public function received(Ticket $ticket): void
    {
        $this->send($this->departmentAudience($ticket), new NewTicket($ticket));
    }

    public function transferred(Ticket $ticket, User $actor): void
    {
        $this->send($this->departmentAudience($ticket)->reject(fn (User $u) => $u->id === $actor->id), new NewTicket($ticket));
    }

    public function assigned(Ticket $ticket, ?User $agent, User $actor): void
    {
        if ($agent && $agent->id !== $actor->id) {
            $this->send(collect([$agent]), new TicketAgent($ticket));
        }
    }

    /** Destinataires d'un nouveau ticket (ou d'un ticket transfere). */
    public function departmentAudience(Ticket $ticket): Collection
    {
        $members = $ticket->department_id
            ? $this->users($this->access->activeMemberIds((int) $ticket->department_id))
                ->filter(fn (User $u) => $this->access->canView($u, $ticket))
            : collect();

        return $members->isNotEmpty() ? $members->values() : $this->supervisors((int) $ticket->company_id);
    }

    /** Admin et utilisateurs qui voient tous les tickets de l'entreprise. */
    public function supervisors(int $companyId): Collection
    {
        $ids = User::withoutGlobalScopes([CompanyScope::class, ActiveScope::class])
            ->where('users.company_id', $companyId)
            ->where('users.status', 'active')
            ->whereHas('roles', fn ($q) => $q->whereIn('name', ['admin', 'employee']))
            ->pluck('users.id')
            ->all();

        return $this->users($ids)->filter(fn (User $u) => $this->access->seesAll($u))->values();
    }

    private function users(array $ids): Collection
    {
        return $ids ? User::withoutGlobalScopes([CompanyScope::class, ActiveScope::class])->whereIn('id', $ids)->get() : collect();
    }

    private function send(Collection $users, object $notification): void
    {
        if ($users->isEmpty()) {
            return;
        }

        try {
            Notification::send($users, $notification);
        } catch (Throwable $e) {
            // Une notification interne en echec ne doit jamais bloquer le ticket
            report($e);
        }
    }

}
