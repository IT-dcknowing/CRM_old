<?php

namespace App\Console\Commands;

use App\Services\Tickets\TicketClientNotifier;
use Illuminate\Console\Command;

/**
 * Relance les e-mails au client en attente ou en echec (paragraphe 9.2).
 * Planifiee toutes les 5 minutes ; fonctionne sans file d'attente permanente.
 */
class TicketRetryNotifications extends Command
{

    protected $signature = 'tickets:retry-notifications {--limit=50 : Nombre maximal d\'e-mails traites}';

    protected $description = 'Relance les e-mails du module Tickets en attente ou en echec';

    public function handle(TicketClientNotifier $notifier): int
    {
        [$sent, $failed] = $notifier->retryDue(max(1, (int) $this->option('limit')));

        $this->info("E-mails envoyes : {$sent} ; toujours en echec : {$failed}.");

        return self::SUCCESS;
    }

}
