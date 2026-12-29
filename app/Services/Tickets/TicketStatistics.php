<?php

namespace App\Services\Tickets;

use App\Enums\TicketStatus;
use App\Models\Team;
use App\Models\TicketService;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Indicateurs du tableau de bord des tickets (cahier des charges, 12).
 *
 * Calcules sur les donnees reelles, dans le perimetre visible par
 * l'utilisateur (la Direction voit tout, un collaborateur son departement)
 * et selon les filtres : periode de reception, departement, service, statut.
 */
class TicketStatistics
{

    public function __construct(private readonly TicketListQuery $lists)
    {
    }

    /**
     * @param array{start?:mixed, end?:mixed, department?:mixed, service?:mixed, status?:mixed} $filters
     */
    public function compute(User $user, array $filters = []): array
    {
        $base = fn (): Builder => $this->lists->applyFilters($this->lists->visible($user), $filters);
        $actifs = TicketStatus::activeValues();

        // Repartition par statut : une requete groupee
        $parStatut = $base()->reorder()->toBase()
            ->select('tickets.status', DB::raw('COUNT(*) as total'))
            ->groupBy('tickets.status')
            ->pluck('total', 'status')
            ->map(fn ($n) => (int) $n);

        $statuts = [];

        foreach (TicketStatus::cases() as $status) {
            $statuts[$status->value] = $parStatut[$status->value] ?? 0;
        }

        $nonAttribues = $base()->whereIn('tickets.status', $actifs)->whereNull('tickets.agent_id')->count();
        $enRetard = $base()->whereIn('tickets.status', $actifs)
            ->whereNotNull('tickets.due_date')
            ->whereDate('tickets.due_date', '<', now()->toDateString())
            ->count();
        $aOrienter = $this->lists->applyView($base(), 'to_orient', $user)->count();

        // Temps moyen de traitement : de la reception a « Termine »
        $moyenne = $base()->reorder()->toBase()
            ->whereNotNull('tickets.resolved_at')
            ->selectRaw('AVG(TIMESTAMPDIFF(SECOND, tickets.created_at, tickets.resolved_at)) as moyenne')
            ->value('moyenne');

        return [
            'total' => array_sum($statuts),
            'statuses' => $statuts,
            'unassigned' => $nonAttribues,
            'late' => $enRetard,
            'to_orient' => $aOrienter,
            'avg_treatment_seconds' => $moyenne !== null ? (int) round((float) $moyenne) : null,
            'by_department' => $this->repartition($base(), 'department_id', Team::withoutGlobalScopes()->pluck('team_name', 'id')->all(), __('tickets.noDepartment')),
            'by_service' => $this->repartition($base(), 'service_id', TicketService::withoutGlobalScopes()->pluck('label', 'id')->all(), __('tickets.none')),
        ];
    }

    /** Duree lisible : heures sous 48 h, jours au-dela. */
    public static function formatDuration(?int $seconds): string
    {
        if ($seconds === null) {
            return '--';
        }

        $heures = $seconds / 3600;

        return $heures < 48
            ? __('tickets.stats.hours', ['n' => number_format($heures, 1, ',', ' ')])
            : __('tickets.stats.days', ['n' => number_format($heures / 24, 1, ',', ' ')]);
    }

    /** @return array<int, array{label:string, count:int, share:float}> Trie par volume decroissant. */
    private function repartition(Builder $query, string $colonne, array $libelles, string $libelleVide): array
    {
        $lignes = $query->reorder()->toBase()
            ->select('tickets.' . $colonne . ' as cle', DB::raw('COUNT(*) as total'))
            ->groupBy('tickets.' . $colonne)
            ->orderByDesc('total')
            ->get();

        $total = max((int) $lignes->sum('total'), 1);

        return $lignes->map(fn ($ligne) => [
            'label' => $ligne->cle !== null ? ($libelles[$ligne->cle] ?? ('#' . $ligne->cle)) : $libelleVide,
            'count' => (int) $ligne->total,
            'share' => round(((int) $ligne->total) * 100 / $total, 1),
        ])->all();
    }

}
