<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Referentiels du module Tickets alimente par le Portail Clients.
 *
 * 1. ticket_services : catalogue des services que le portail peut demander
 *    (abonnement a une application, expertise comptable...). Chaque service
 *    designe le departement (table teams) qui traite la demande. Un service
 *    sans departement, ou un code inconnu envoye par le portail, place le
 *    ticket dans la file « a orienter » : l'orientation automatique n'est
 *    jamais obligatoire.
 *
 *    Le portail ne connait que le code du service, jamais les departements :
 *    l'organisation interne peut evoluer sans toucher au portail.
 *
 * 2. ticket_types devient la « nature de la demande » (devis, information,
 *    adhesion...). Les neuf types fournis par Worksuite (Bug, Suggestion...)
 *    n'ont jamais servi au cabinet : ils sont remplaces, sauf s'ils sont deja
 *    rattaches a un ticket.
 *
 * 3. Canal « Portail Clients » dans ticket_channels, origine des tickets
 *    recus par l'API.
 *
 * Aucune cle etrangere vers les tables existantes : la base de production
 * n'en a plus aucune (voir 2026_10_01_000000_restaure_les_index_et_cles_primaires)
 * et l'integrite est assuree par l'application, comme ailleurs dans le projet.
 *
 * Reversible : down() supprime ce que up() a cree et retablit les types
 * Worksuite.
 */
return new class extends Migration
{

    /**
     * code => [libelle, nom du departement (teams.team_name) ou null].
     * Point de depart valide le 29/12/2026, modifiable ensuite dans
     * Parametres > Tickets.
     */
    private array $services = [
        'abonnement_application' => ["Abonnement à une application", 'Transformation Digitale'],
        'demonstration_application' => ["Démonstration d'une application", 'Transformation Digitale'],
        'developpement_specifique' => ['Développement / solution sur mesure', 'Transformation Digitale'],
        'expertise_comptable' => ['Expertise comptable / adhésion au cabinet', 'Assistance Comptable'],
        'tenue_comptable' => ['Tenue de comptabilité', 'Assistance Comptable'],
        'fiscalite' => ['Déclarations et conseil fiscal', 'Fiscalité'],
        'formation' => ['Inscription à une formation', 'Formation'],
        'levee_de_fonds' => ['Accompagnement en levée de fonds', 'Levée de Fonds'],
        'adhesion_cga' => ['Adhésion CGA', 'Apporteurs CGA'],
        'ressources_humaines' => ['Recrutement et ressources humaines', 'Ressource Humain'],
        'autre' => ['Autre demande', null],
    ];

    /** code => libelle de la nature de la demande. */
    private array $natures = [
        'information' => "Demande d'information",
        'devis' => 'Demande de devis',
        'adhesion' => "Demande d'adhésion",
        'abonnement' => "Demande d'abonnement",
        'assistance_technique' => 'Assistance technique',
        'developpement_specifique' => 'Développement spécifique',
        'administratif' => 'Demande administrative',
        'contractuel' => 'Demande contractuelle',
    ];

    /** Types installes par Worksuite, retablis par down(). */
    private array $typesWorksuite = [
        'Bug', 'Suggestion', 'Question', 'Sales', 'Code', 'Management', 'Problem', 'Incident', 'Feature Request',
    ];

    private string $canal = 'Portail Clients';

    public function up(): void
    {
        $companyId = DB::table('companies')->orderBy('id')->value('id');
        $now = now();

        /* 1. Catalogue des services. */
        if (!Schema::hasTable('ticket_services')) {
            Schema::create('ticket_services', function (Blueprint $table) {
                $table->increments('id');
                $table->unsignedInteger('company_id')->nullable()->index();
                $table->string('code', 100)->unique();
                $table->string('label', 191);
                // Departement charge du traitement ; null = « a orienter ».
                $table->unsignedInteger('department_id')->nullable()->index();
                $table->boolean('is_active')->default(true);
                $table->unsignedSmallInteger('position')->default(0);
                $table->timestamps();
            });
        }

        $departements = $this->departementsParNomNormalise();
        $position = 0;

        foreach ($this->services as $code => [$label, $nomDepartement]) {
            $departmentId = $nomDepartement ? ($departements[$this->normaliser($nomDepartement)] ?? null) : null;

            DB::table('ticket_services')->updateOrInsert(
                ['code' => $code],
                [
                    'company_id' => $companyId,
                    'label' => $label,
                    'department_id' => $departmentId,
                    'is_active' => true,
                    'position' => $position += 10,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]
            );
        }

        /* 2. Natures de la demande (ticket_types). */
        if (!Schema::hasColumn('ticket_types', 'code')) {
            Schema::table('ticket_types', function (Blueprint $table) {
                $table->string('code', 100)->nullable()->after('type');
                $table->unique('code', 'ticket_types_code_unique');
            });
        }

        $typesUtilises = DB::table('tickets')->whereNotNull('type_id')->distinct()->pluck('type_id');

        DB::table('ticket_types')
            ->whereIn('type', $this->typesWorksuite)
            ->whereNull('code')
            ->whereNotIn('id', $typesUtilises)
            ->delete();

        foreach ($this->natures as $code => $label) {
            DB::table('ticket_types')->updateOrInsert(
                ['code' => $code],
                ['company_id' => $companyId, 'type' => $label, 'created_at' => $now, 'updated_at' => $now]
            );
        }

        /* 3. Canal d'origine des tickets recus par l'API. */
        if (!DB::table('ticket_channels')->where('channel_name', $this->canal)->exists()) {
            DB::table('ticket_channels')->insert([
                'company_id' => $companyId,
                'channel_name' => $this->canal,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }
    }

    public function down(): void
    {
        $companyId = DB::table('companies')->orderBy('id')->value('id');
        $now = now();

        $canalId = DB::table('ticket_channels')->where('channel_name', $this->canal)->value('id');

        if ($canalId && !DB::table('tickets')->where('channel_id', $canalId)->exists()) {
            DB::table('ticket_channels')->where('id', $canalId)->delete();
        }

        if (Schema::hasColumn('ticket_types', 'code')) {
            $typesUtilises = DB::table('tickets')->whereNotNull('type_id')->distinct()->pluck('type_id');

            DB::table('ticket_types')
                ->whereIn('code', array_keys($this->natures))
                ->whereNotIn('id', $typesUtilises)
                ->delete();

            Schema::table('ticket_types', function (Blueprint $table) {
                $table->dropUnique('ticket_types_code_unique');
                $table->dropColumn('code');
            });
        }

        foreach ($this->typesWorksuite as $type) {
            if (!DB::table('ticket_types')->where('type', $type)->exists()) {
                DB::table('ticket_types')->insert([
                    'company_id' => $companyId, 'type' => $type, 'created_at' => $now, 'updated_at' => $now,
                ]);
            }
        }

        Schema::dropIfExists('ticket_services');
    }

    /** team_name normalise => id, pour retrouver « Fiscalité » quel que soit l'encodage des accents. */
    private function departementsParNomNormalise(): array
    {
        return DB::table('teams')->get(['id', 'team_name'])
            ->mapWithKeys(fn ($team) => [$this->normaliser($team->team_name) => $team->id])
            ->all();
    }

    private function normaliser(string $nom): string
    {
        return Str::lower(trim(Str::ascii($nom)));
    }

};
