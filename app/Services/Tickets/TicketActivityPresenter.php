<?php

namespace App\Services\Tickets;

use App\Enums\TicketPriority;
use App\Enums\TicketStatus;
use App\Models\Team;
use App\Models\TicketActivity;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Collection;

/**
 * Traduit l'historique d'un ticket (TicketActivityLogger) en phrases
 * lisibles : « Statut : Ouvert → En cours », « Attribué à Awa Kone »...
 *
 * Les identifiants enregistres (collaborateurs, departements) sont resolus
 * en une requete par type, quel que soit le nombre d'evenements.
 */
class TicketActivityPresenter
{

    /**
     * @param Collection<int, TicketActivity> $activities
     * @return Collection<int, array{id:int, text:string, by:string, at:?Carbon, reason:?string}>
     */
    public function present(Collection $activities): Collection
    {
        $userIds = [];
        $departmentIds = [];

        foreach ($activities as $activity) {
            $details = (array) $activity->change_details;

            if ($activity->type === TicketActivityLogger::ASSIGN) {
                array_push($userIds, $details['from'] ?? null, $details['to'] ?? null);
            }

            if ($activity->type === TicketActivityLogger::DEPARTMENT) {
                array_push($departmentIds, $details['from'] ?? null, $details['to'] ?? null);
            }
        }

        $users = User::withoutGlobalScopes()->whereIn('id', array_filter($userIds))->pluck('name', 'id');
        $departments = Team::withoutGlobalScopes()->whereIn('id', array_filter($departmentIds))->pluck('team_name', 'id');

        return $activities->map(fn (TicketActivity $activity) => [
            'id' => $activity->id,
            'text' => $this->text($activity, $users, $departments),
            'by' => (((array) $activity->change_details)['by'] ?? null) === 'portal'
                ? __('tickets.activity.portal')
                : ($activity->user?->name ?? __('tickets.activity.empty')),
            'at' => $activity->created_at,
            'reason' => $activity->type === TicketActivityLogger::DEPARTMENT ? $activity->content : null,
        ]);
    }

    private function text(TicketActivity $activity, Collection $users, Collection $departments): string
    {
        $d = (array) $activity->change_details;
        $vide = __('tickets.activity.empty');

        return match ($activity->type) {
            TicketActivityLogger::CREATE => __('tickets.activity.create'),
            TicketActivityLogger::STATUS => __(!empty($d['reopened']) ? 'tickets.activity.reopened' : 'tickets.activity.status', [
                'from' => TicketStatus::tryFrom((string) ($d['from'] ?? ''))?->label() ?? $vide,
                'to' => TicketStatus::tryFrom((string) ($d['to'] ?? ''))?->label() ?? $vide,
            ]),
            TicketActivityLogger::ASSIGN => empty($d['to'])
                ? __('tickets.activity.unassign', ['from' => $users[$d['from'] ?? 0] ?? $vide])
                : __('tickets.activity.assign', ['to' => $users[$d['to']] ?? $vide]),
            TicketActivityLogger::DEPARTMENT => __('tickets.activity.department', [
                'from' => $departments[$d['from'] ?? 0] ?? __('tickets.noDepartment'),
                'to' => $departments[$d['to'] ?? 0] ?? __('tickets.noDepartment'),
            ]),
            TicketActivityLogger::PRIORITY => __('tickets.activity.priority', [
                'from' => TicketPriority::tryFrom((string) ($d['from'] ?? ''))?->label() ?? $vide,
                'to' => TicketPriority::tryFrom((string) ($d['to'] ?? ''))?->label() ?? $vide,
            ]),
            TicketActivityLogger::DUE_DATE => __('tickets.activity.due_date', [
                'from' => $this->date($d['from'] ?? null) ?? $vide,
                'to' => $this->date($d['to'] ?? null) ?? $vide,
            ]),
            TicketActivityLogger::REPLY => __('tickets.activity.reply'),
            TicketActivityLogger::NOTE => __('tickets.activity.note'),
            // Evenements anterieurs au module (journal natif de Worksuite)
            default => (string) ($activity->details ?? $activity->type),
        };
    }

    private function date(?string $value): ?string
    {
        if (!$value) {
            return null;
        }

        try {
            return Carbon::parse($value)->translatedFormat(company()?->date_format ?? 'd/m/Y');
        } catch (\Throwable) {
            return $value;
        }
    }

}
