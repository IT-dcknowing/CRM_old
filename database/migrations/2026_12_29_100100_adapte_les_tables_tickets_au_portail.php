<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Adapte les tables du module Tickets natif (Worksuite) au cahier des charges
 * du Portail Clients.
 *
 * tickets
 *   - status passe de enum(open, pending, resolved, closed) a varchar(20) pour
 *     accueillir les six statuts : open (Ouvert), todo (A faire),
 *     in_progress (En cours), pending (En attente du client),
 *     resolved (Termine), closed (Ferme). Les quatre valeurs d'origine gardent
 *     leur sens : aucune donnee n'est convertie. Un varchar plutot qu'un enum
 *     elargi : les valeurs autorisees sont controlees par App\Enums\TicketStatus,
 *     et un futur statut ne demandera pas d'ALTER TABLE.
 *   - reference : TCK-AAAA-NNNN, unique.
 *   - department_id : departement charge (teams) ; null = « a orienter ».
 *   - service_id : service demande (ticket_services).
 *   - source : portal ou internal.
 *   - api_client_id + external_reference : identifiant de la demande cote
 *     portail. L'index unique sur le couple garantit qu'une meme demande ne
 *     cree jamais deux tickets, meme envoyee deux fois au meme instant (RG19).
 *     MySQL accepte plusieurs NULL dans un index unique : les tickets crees
 *     dans TaskFlow ne sont pas concernes.
 *   - external_payload_hash : empreinte des champs compares lors d'un renvoi.
 *   - requester_* : coordonnees telles que saisies sur le portail, conservees
 *     meme si la fiche client evolue ensuite.
 *   - due_date, taken_at, resolved_at : echeance, prise en charge et
 *     finalisation (temps moyen de traitement, tickets en retard).
 *   - metadata : informations libres transmises par le portail.
 *
 * ticket_files.visible_to_client : un document n'apparait dans l'espace client
 *   que s'il y a ete explicitement mis a disposition.
 *
 * ticket_activities : department_id et change_details (anciennes et nouvelles
 *   valeurs), pour la tracabilite demandee au paragraphe 14.4.
 *
 * client_details : portal_client_id (identifiant du client cote portail) et
 *   possible_duplicate_of (fiche creee alors qu'un autre client a le meme
 *   telephone : signalee, jamais fusionnee automatiquement).
 *
 * Index : la base de production a perdu ceux des tables tickets. On cree ceux
 * qu'utilisent le module et l'espace client, s'ils n'existent pas deja.
 * Pas de cle etrangere sur ces tables existantes (convention du projet).
 */
return new class extends Migration
{

    private const PREFIXE = 'idx_tk_';

    /** table => [nom court => colonnes]. */
    private array $index = [
        'tickets' => [
            'user' => ['user_id'],
            'departement_statut' => ['department_id', 'status'],
            'agent_statut' => ['agent_id', 'status'],
            'statut' => ['status'],
            'service' => ['service_id'],
            'cree_le' => ['created_at'],
        ],
        'ticket_replies' => [
            'ticket' => ['ticket_id'],
        ],
        'ticket_files' => [
            'reponse' => ['ticket_reply_id'],
        ],
        'ticket_activities' => [
            'ticket' => ['ticket_id'],
        ],
    ];

    public function up(): void
    {
        DB::statement("ALTER TABLE tickets MODIFY status VARCHAR(20) NOT NULL DEFAULT 'open'");

        Schema::table('tickets', function (Blueprint $table) {
            $table->string('reference', 20)->nullable()->after('ticket_number');
            $table->unsignedInteger('department_id')->nullable()->after('group_id');
            $table->unsignedInteger('service_id')->nullable()->after('department_id');
            $table->string('source', 20)->default('internal')->after('service_id');
            $table->unsignedInteger('api_client_id')->nullable()->after('source');
            $table->string('external_reference', 100)->nullable()->after('api_client_id');
            $table->char('external_payload_hash', 64)->nullable()->after('external_reference');
            $table->string('requester_name', 150)->nullable()->after('external_payload_hash');
            $table->string('requester_email', 191)->nullable()->after('requester_name');
            $table->string('requester_phone', 30)->nullable()->after('requester_email');
            $table->string('requester_company', 150)->nullable()->after('requester_phone');
            $table->date('due_date')->nullable()->after('close_date');
            $table->timestamp('taken_at')->nullable()->after('due_date');
            $table->timestamp('resolved_at')->nullable()->after('taken_at');
            $table->json('metadata')->nullable()->after('resolved_at');

            $table->unique('reference', 'tickets_reference_unique');
            $table->unique(['api_client_id', 'external_reference'], 'tickets_demande_portail_unique');
        });

        Schema::table('ticket_files', function (Blueprint $table) {
            $table->boolean('visible_to_client')->default(false)->after('size');
        });

        Schema::table('ticket_activities', function (Blueprint $table) {
            $table->unsignedInteger('department_id')->nullable()->after('group_id');
            $table->json('change_details')->nullable()->after('content');
        });

        Schema::table('client_details', function (Blueprint $table) {
            $table->string('portal_client_id', 100)->nullable()->after('user_id');
            $table->unsignedInteger('possible_duplicate_of')->nullable()->after('portal_client_id');
            $table->index('portal_client_id', self::PREFIXE . 'client_details_portail');
        });

        foreach ($this->index as $table => $index) {
            foreach ($index as $nom => $colonnes) {
                if (!$this->indexExiste($table, $colonnes)) {
                    Schema::table($table, fn (Blueprint $t) => $t->index($colonnes, self::PREFIXE . $table . '_' . $nom));
                }
            }
        }
    }

    public function down(): void
    {
        foreach ($this->index as $table => $index) {
            foreach (array_keys($index) as $nom) {
                $this->supprimerIndexSiPresent($table, self::PREFIXE . $table . '_' . $nom);
            }
        }

        Schema::table('client_details', function (Blueprint $table) {
            $table->dropIndex(self::PREFIXE . 'client_details_portail');
            $table->dropColumn(['portal_client_id', 'possible_duplicate_of']);
        });

        Schema::table('ticket_activities', function (Blueprint $table) {
            $table->dropColumn(['department_id', 'change_details']);
        });

        Schema::table('ticket_files', function (Blueprint $table) {
            $table->dropColumn('visible_to_client');
        });

        Schema::table('tickets', function (Blueprint $table) {
            $table->dropUnique('tickets_reference_unique');
            $table->dropUnique('tickets_demande_portail_unique');
            $table->dropColumn([
                'reference', 'department_id', 'service_id', 'source', 'api_client_id', 'external_reference',
                'external_payload_hash', 'requester_name', 'requester_email', 'requester_phone',
                'requester_company', 'due_date', 'taken_at', 'resolved_at', 'metadata',
            ]);
        });

        // Les deux statuts ajoutes n'existent pas dans l'enum d'origine : on
        // les ramene au plus proche avant de restreindre la colonne.
        DB::table('tickets')->where('status', 'todo')->update(['status' => 'open']);
        DB::table('tickets')->where('status', 'in_progress')->update(['status' => 'pending']);
        DB::statement("ALTER TABLE tickets MODIFY status ENUM('open','pending','resolved','closed') NOT NULL DEFAULT 'open'");
    }

    /** Vrai si un index existant commence deja par ces colonnes (le recreer serait redondant). */
    private function indexExiste(string $table, array $colonnes): bool
    {
        $parIndex = collect(DB::select('SHOW INDEX FROM `' . $table . '`'))
            ->groupBy('Key_name')
            ->map(fn ($lignes) => $lignes->sortBy('Seq_in_index')->pluck('Column_name')->all());

        return $parIndex->contains(fn ($cols) => array_slice($cols, 0, count($colonnes)) === $colonnes);
    }

    private function supprimerIndexSiPresent(string $table, string $nom): void
    {
        $existe = collect(DB::select('SHOW INDEX FROM `' . $table . '` WHERE Key_name = ?', [$nom]))->isNotEmpty();

        if ($existe) {
            Schema::table($table, fn (Blueprint $t) => $t->dropIndex($nom));
        }
    }

};
