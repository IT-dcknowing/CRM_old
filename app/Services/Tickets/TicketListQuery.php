<?php

namespace App\Services\Tickets;

use App\Enums\TicketStatus;
use App\Models\Ticket;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;

/**
 * Requetes des listes de tickets (cahier des charges, 4.2 et 4.3).
 *
 * Une seule definition des vues (« Non attribues », « Mes tickets »...) sert
 * au tableau, aux compteurs des onglets et au tableau de bord : un compteur
 * annonce toujours le nombre de lignes que la vue affiche.
 *
 * Toutes les requetes partent de visible() : la visibilite par departement
 * (TicketAccess) s'applique avant tout filtre.
 */
class TicketListQuery
{

    const VIEWS = ['all', 'unassigned', 'mine', 'in_progress', 'pending', 'resolved', 'closed', 'to_orient'];

    public function __construct(private readonly TicketRoutingService $routing)
    {
    }

    /** Tickets visibles par l'utilisateur. */
    public function visible(User $user): Builder
    {
        return Ticket::query()->visibleTo($user);
    }

    /**
     * - unassigned : a traiter, sans collaborateur ;
     * - mine       : a traiter, attribues a l'utilisateur ;
     * - to_orient  : a traiter, sans departement actif.
     */
    public function applyView(Builder $query, ?string $view, User $user): Builder
    {
        $actifs = TicketStatus::activeValues();

        return match ($view) {
            'unassigned' => $query->whereIn('tickets.status', $actifs)->whereNull('tickets.agent_id'),
            'mine' => $query->whereIn('tickets.status', $actifs)->where('tickets.agent_id', $user->id),
            'in_progress' => $query->where('tickets.status', TicketStatus::InProgress->value),
            'pending' => $query->where('tickets.status', TicketStatus::Pending->value),
            'resolved' => $query->where('tickets.status', TicketStatus::Resolved->value),
            'closed' => $query->where('tickets.status', TicketStatus::Closed->value),
            'to_orient' => $this->routing->applyToOrient($query->whereIn('tickets.status', $actifs)),
            default => $query,
        };
    }

    /**
     * Filtres du tableau. Valeurs vides ou « all » ignorees.
     *
     * @param array{department?:mixed, status?:mixed, priority?:mixed, service?:mixed, application?:mixed, client?:mixed, agent?:mixed, start?:mixed, end?:mixed, search?:mixed} $filters
     */
    public function applyFilters(Builder $query, array $filters): Builder
    {
        $valeur = fn (string $cle) => isset($filters[$cle]) && $filters[$cle] !== '' && $filters[$cle] !== 'all' && $filters[$cle] !== null
            ? $filters[$cle] : null;

        if (($departement = $valeur('department')) !== null) {
            $departement === 'none'
                ? $query->whereNull('tickets.department_id')
                : $query->where('tickets.department_id', (int) $departement);
        }

        if (($statut = $valeur('status')) !== null && in_array($statut, TicketStatus::values(), true)) {
            $query->where('tickets.status', $statut);
        }

        if (($priorite = $valeur('priority')) !== null) {
            $query->where('tickets.priority', $priorite);
        }

        if (($service = $valeur('service')) !== null) {
            $query->where('tickets.service_id', (int) $service);
        }

        if (($application = $valeur('application')) !== null) {
            $query->where('tickets.application', (string) $application);
        }

        if (($client = $valeur('client')) !== null) {
            $query->where('tickets.user_id', (int) $client);
        }

        if (($agent = $valeur('agent')) !== null) {
            $agent === 'none'
                ? $query->whereNull('tickets.agent_id')
                : $query->where('tickets.agent_id', (int) $agent);
        }

        if ($debut = $this->date($valeur('start'))) {
            $query->where('tickets.created_at', '>=', $debut->startOfDay());
        }

        if ($fin = $this->date($valeur('end'))) {
            $query->where('tickets.created_at', '<=', $fin->endOfDay());
        }

        if (($recherche = $valeur('search')) !== null) {
            $motif = '%' . addcslashes(trim((string) $recherche), '%_\\') . '%';

            $query->where(function (Builder $q) use ($motif) {
                $q->where('tickets.reference', 'like', $motif)
                    ->orWhere('tickets.subject', 'like', $motif)
                    ->orWhere('tickets.application', 'like', $motif)
                    ->orWhere('tickets.requester_name', 'like', $motif)
                    ->orWhere('tickets.requester_company', 'like', $motif)
                    ->orWhere('tickets.requester_email', 'like', $motif)
                    ->orWhere('tickets.external_reference', 'like', $motif)
                    ->orWhereHas('requester', fn (Builder $u) => $u->where('name', 'like', $motif));
            });
        }

        return $query;
    }

    /** @return array<string,int> Nombre de tickets de chaque vue. */
    public function counts(User $user): array
    {
        $compteurs = [];

        foreach (self::VIEWS as $vue) {
            $compteurs[$vue] = $this->applyView($this->visible($user), $vue, $user)->count();
        }

        return $compteurs;
    }

    /** Dates recues au format de l'entreprise ou au format ISO. */
    private function date(mixed $valeur): ?Carbon
    {
        if ($valeur === null) {
            return null;
        }

        try {
            return preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $valeur)
                ? Carbon::createFromFormat('Y-m-d', (string) $valeur)
                : Carbon::createFromFormat(company()->date_format, (string) $valeur);
        } catch (\Throwable) {
            return null;
        }
    }

}
