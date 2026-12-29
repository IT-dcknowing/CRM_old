<?php

namespace App\Services\Tickets;

use App\Enums\TicketStatus;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Regles d'acces aux tickets, en un seul endroit : la liste, les compteurs,
 * le tableau de bord, la fiche et les actions s'appuient tous sur cette classe.
 *
 * Il n'y a pas de role « responsable de departement » (decision du
 * 29/12/2026) : l'appartenance au departement (employee_details.department_id)
 * suffit.
 *
 * - Voir : l'administrateur et view_tickets « all » (DG, DGA) voient tout.
 *   Tout autre niveau de view_tickets donne les tickets du departement de
 *   l'utilisateur et ceux qui lui sont attribues. « none » ne donne rien.
 * - Traiter (prendre en charge, attribuer, transferer, changer le statut,
 *   la priorite ou l'echeance, ajouter une note) : voir le ticket et avoir
 *   edit_tickets different de « none ».
 * - Repondre au client : traiter le ticket et avoir reply_ticket_client.
 * - Rouvrir : un ticket termine se rouvre par qui peut le traiter ; un ticket
 *   ferme ne se rouvre que par qui voit tous les tickets (RG17).
 *
 * L'administrateur passe outre toutes ces restrictions.
 */
class TicketAccess
{

    /** user_id => department_id, memorise le temps de la requete. */
    private array $departements = [];

    public function isAdmin(User $user): bool
    {
        return $user->roles->pluck('name')->contains('admin');
    }

    public function seesAll(User $user): bool
    {
        return $this->isAdmin($user) || $user->permission('view_tickets') === 'all';
    }

    public function departmentOf(User $user): ?int
    {
        if (!array_key_exists($user->id, $this->departements)) {
            $id = DB::table('employee_details')->where('user_id', $user->id)->value('department_id');
            $this->departements[$user->id] = $id ? (int) $id : null;
        }

        return $this->departements[$user->id];
    }

    public function canView(User $user, Ticket $ticket): bool
    {
        if ($this->seesAll($user)) {
            return true;
        }

        if ($user->permission('view_tickets') === 'none') {
            return false;
        }

        if ((int) $ticket->agent_id === (int) $user->id) {
            return true;
        }

        $departement = $this->departmentOf($user);

        return $departement !== null && (int) $ticket->department_id === $departement;
    }

    public function canTreat(User $user, Ticket $ticket): bool
    {
        return $this->canView($user, $ticket)
            && ($this->isAdmin($user) || $user->permission('edit_tickets') !== 'none');
    }

    public function canReplyToClient(User $user, Ticket $ticket): bool
    {
        return $this->canTreat($user, $ticket)
            && ($this->isAdmin($user) || $user->permission('reply_ticket_client') === 'all');
    }

    public function canReopen(User $user, Ticket $ticket): bool
    {
        if (!$this->canTreat($user, $ticket)) {
            return false;
        }

        return $ticket->status !== TicketStatus::Closed->value || $this->seesAll($user);
    }

    /** Restreint une requete aux tickets que l'utilisateur peut voir. */
    public function applyVisibility(Builder $query, User $user): Builder
    {
        if ($this->seesAll($user)) {
            return $query;
        }

        if ($user->permission('view_tickets') === 'none') {
            return $query->whereRaw('1 = 0');
        }

        $departement = $this->departmentOf($user);
        $table = $query->getModel()->getTable();

        return $query->where(function (Builder $q) use ($user, $departement, $table) {
            $q->where($table . '.agent_id', $user->id);

            if ($departement !== null) {
                $q->orWhere($table . '.department_id', $departement);
            }
        });
    }

    /** L'utilisateur est un collaborateur actif de ce departement. */
    public function isActiveMemberOf(int $userId, int $departmentId): bool
    {
        return $this->activeMembersQuery($departmentId)->where('users.id', $userId)->exists();
    }

    public function departmentHasActiveMembers(int $departmentId): bool
    {
        return $this->activeMembersQuery($departmentId)->exists();
    }

    /** @return int[] Collaborateurs actifs du departement. */
    public function activeMemberIds(int $departmentId): array
    {
        return $this->activeMembersQuery($departmentId)->pluck('users.id')->map(fn ($id) => (int) $id)->all();
    }

    private function activeMembersQuery(int $departmentId)
    {
        return DB::table('employee_details')
            ->join('users', 'users.id', '=', 'employee_details.user_id')
            ->where('employee_details.department_id', $departmentId)
            ->where('users.status', 'active');
    }

}
