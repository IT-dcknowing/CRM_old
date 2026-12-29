<?php

namespace App\Services\Tickets;

use App\Models\Ticket;
use App\Models\TicketService;
use App\Models\TicketType;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;

/**
 * Orientation automatique d'une demande vers un departement, a partir du
 * service demande sur le portail (decision du 29/12/2026).
 *
 * L'orientation n'est jamais obligatoire : un service absent, inconnu,
 * inactif ou sans departement laisse le ticket « a orienter », et tout
 * utilisateur habilite peut ensuite le transferer.
 *
 * Est aussi « a orienter » un ticket dont le departement n'a aucun
 * collaborateur actif : personne ne le verrait sinon (decision du 29/12/2026).
 * Le departement est conserve, pour que le ticket apparaisse des qu'un
 * collaborateur y est rattache.
 */
class TicketRoutingService
{

    public function __construct(private readonly TicketAccess $access)
    {
    }

    /**
     * @return array{service: ?TicketService, department_id: ?int}
     */
    public function route(?string $serviceInput): array
    {
        $service = $this->findService($serviceInput);

        return [
            'service' => $service,
            'department_id' => $service?->department_id ? (int) $service->department_id : null,
        ];
    }

    /** Service actif correspondant au code (de preference) ou au libelle saisi. */
    public function findService(?string $input): ?TicketService
    {
        $key = $this->normalize($input);

        if ($key === '') {
            return null;
        }

        $services = TicketService::withoutGlobalScopes()->where('is_active', true)->get();

        return $services->first(fn ($s) => $this->normalize($s->code) === $key)
            ?? $services->first(fn ($s) => $this->normalize($s->label) === $key);
    }

    /** Nature de la demande (ticket_types) correspondant au code ou au libelle saisi. */
    public function findRequestType(?string $input): ?TicketType
    {
        $key = $this->normalize($input);

        if ($key === '') {
            return null;
        }

        $types = TicketType::withoutGlobalScopes()->get();

        return $types->first(fn ($t) => $t->code && $this->normalize($t->code) === $key)
            ?? $types->first(fn ($t) => $this->normalize($t->type) === $key);
    }

    /** Le ticket doit etre oriente manuellement. */
    public function needsOrientation(Ticket $ticket): bool
    {
        return !$ticket->department_id || !$this->access->departmentHasActiveMembers((int) $ticket->department_id);
    }

    /**
     * Restreint une requete aux tickets « a orienter » : sans departement, ou
     * dont le departement n'a aucun collaborateur actif.
     */
    public function applyToOrient(Builder $query): Builder
    {
        $table = $query->getModel()->getTable();

        return $query->where(function (Builder $q) use ($table) {
            $q->whereNull($table . '.department_id')
                ->orWhereNotExists(function ($sub) use ($table) {
                    $sub->selectRaw('1')
                        ->from('employee_details')
                        ->join('users', 'users.id', '=', 'employee_details.user_id')
                        ->whereColumn('employee_details.department_id', $table . '.department_id')
                        ->where('users.status', 'active');
                });
        });
    }

    /** Comparaison insensible a la casse, aux accents, aux espaces et a la ponctuation. */
    private function normalize(?string $value): string
    {
        return trim(preg_replace('/[^a-z0-9]+/', '_', Str::lower(Str::ascii((string) $value))), '_');
    }

}
