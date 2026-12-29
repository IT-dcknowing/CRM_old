<?php

namespace App\Services\Tickets;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Attribue le numero et la reference d'un nouveau ticket.
 *
 * - reference : TCK-AAAA-NNNN, numerotee par annee (RG02).
 * - ticket_number : numero global, utilise par les URL du module natif
 *   (tickets/{ticketNumber}). Il etait calcule par max()+1, ce qui pouvait
 *   donner deux fois le meme numero a deux demandes simultanees.
 *
 * Les deux compteurs vivent dans ticket_sequences (l'annee 0 porte le compteur
 * global). La ligne est verrouillee (SELECT ... FOR UPDATE) le temps de
 * l'attribution : une seconde demande attend la fin de la premiere.
 */
class TicketReferenceGenerator
{

    /** Annee reservee au compteur global ticket_number. */
    private const GLOBAL = 0;

    /**
     * @return array{ticket_number: int, reference: string}
     */
    public function next(?Carbon $date = null): array
    {
        $year = (int) ($date ?? now())->format('Y');

        return DB::transaction(function () use ($year) {
            $number = $this->increment(self::GLOBAL, fn () => (int) DB::table('tickets')->max('ticket_number'));
            $sequence = $this->increment($year, fn () => 0);

            return [
                'ticket_number' => $number,
                'reference' => sprintf('TCK-%d-%04d', $year, $sequence),
            ];
        });
    }

    /** Incremente le compteur sous verrou ; $initial donne sa valeur de depart s'il n'existe pas. */
    private function increment(int $year, callable $initial): int
    {
        DB::table('ticket_sequences')->insertOrIgnore([
            'year' => $year,
            'last_number' => $initial(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $last = (int) DB::table('ticket_sequences')->where('year', $year)->lockForUpdate()->value('last_number');

        DB::table('ticket_sequences')->where('year', $year)->update([
            'last_number' => $last + 1,
            'updated_at' => now(),
        ]);

        return $last + 1;
    }

}
