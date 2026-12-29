<?php

namespace Tests\Feature\Tickets\Concerns;

use App\Models\ApiClient;
use App\Models\Company;
use App\Models\Role;
use App\Models\Team;
use App\Models\Ticket;
use App\Models\TicketService;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Tests\Feature\Concerns\CreatesCompany;

/**
 * Jeu de donnees des tests du module Tickets.
 *
 * Ces tests utilisent DatabaseTransactions sur une base de test deja migree :
 * recreer la base a chaque lancement (RefreshDatabase) prend plus d'un quart
 * d'heure sur ce projet. Preparer la base une fois, puis apres chaque nouvelle
 * migration :
 *
 *   DB_DATABASE=tacheflux_testing php artisan migrate:fresh --force --seed \
 *       --seeder="Tests\Seeders\TestGlobalCatalogSeeder"
 */
trait TicketFixtures
{

    use CreatesCompany;

    protected Company $company;

    protected User $admin;

    protected function setUpTicketFixtures(): void
    {
        if (!Schema::hasTable('ticket_services') || !Schema::hasColumn('tickets', 'reference')) {
            $this->fail('La base de test n\'est pas migree. Voir l\'en-tete de Tests\Feature\Tickets\Concerns\TicketFixtures.');
        }

        [$this->company, $this->admin] = $this->createCompanyWithAdmin();
    }

    protected function department(string $name): Team
    {
        $team = new Team();
        $team->forceFill(['company_id' => $this->company->id, 'team_name' => $name])->save();

        return $team;
    }

    /**
     * Collaborateur rattache a un departement, avec les niveaux de permission
     * donnes (par defaut ceux du role employee de TaskFlow).
     */
    protected function employee(?Team $department, array $permissions = []): User
    {
        $user = $this->createEmployee($this->company);

        DB::table('employee_details')->insert([
            'user_id' => $user->id,
            'company_id' => $this->company->id,
            'department_id' => $department?->id,
            'employee_id' => 'EMP-' . $user->id,
            'joining_date' => now(),
        ]);

        $this->grant($user, array_merge([
            'view_tickets' => 'both',
            'edit_tickets' => 'both',
            'reply_ticket_client' => 'all',
        ], $permissions));

        return $user;
    }

    /** Fixe les niveaux de permission d'un utilisateur (user_permissions, lue par User::permission()). */
    protected function grant(User $user, array $permissions): void
    {
        $niveaux = DB::table('permission_types')->pluck('id', 'name');

        foreach ($permissions as $name => $level) {
            $permissionId = DB::table('permissions')->where('name', $name)->value('id');
            $this->assertNotNull($permissionId, "Permission absente de la base de test : $name");

            DB::table('user_permissions')->where('user_id', $user->id)->where('permission_id', $permissionId)->delete();
            DB::table('user_permissions')->insert([
                'user_id' => $user->id,
                'permission_id' => $permissionId,
                'permission_type_id' => $niveaux[$level],
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    /** Utilisateur ayant view_tickets « all » (profil DG / DGA), sans departement. */
    protected function director(): User
    {
        return $this->employee(null, ['view_tickets' => 'all', 'edit_tickets' => 'all']);
    }

    protected function service(string $code, ?Team $department): TicketService
    {
        $service = new TicketService();
        $service->forceFill([
            'company_id' => $this->company->id,
            'code' => $code . '_' . Str::lower(Str::random(6)),
            'label' => 'Service ' . $code,
            'department_id' => $department?->id,
            'is_active' => true,
        ])->save();

        return $service;
    }

    protected function apiClient(): ApiClient
    {
        $client = new ApiClient();
        $client->forceFill([
            'company_id' => $this->company->id,
            'name' => 'Portail de test',
            'key_prefix' => 'tfp_' . Str::lower(Str::random(8)),
            'key_hash' => hash('sha256', Str::random(40)),
        ])->save();

        return $client;
    }

    protected function clientUser(string $email = null, ?string $phone = null): User
    {
        $user = new User();
        $user->forceFill([
            'company_id' => $this->company->id,
            'name' => 'Client Existant',
            'email' => $email ?? 'client' . uniqid() . '@exemple.ci',
            'mobile' => $phone,
            'password' => bcrypt('secret'),
            'status' => 'active',
        ])->save();

        $role = Role::withoutGlobalScopes()->where('company_id', $this->company->id)->where('name', 'client')->firstOrFail();
        $user->roles()->attach($role->id);

        DB::table('client_details')->insert([
            'user_id' => $user->id,
            'company_id' => $this->company->id,
            'company_name' => 'Entreprise Existante',
        ]);

        return $user->fresh();
    }

    /** Ticket minimal, hors portail, dans un departement. */
    protected function ticket(?Team $department, array $attributes = []): Ticket
    {
        $ticket = new Ticket();
        $ticket->forceFill(array_merge([
            'company_id' => $this->company->id,
            'user_id' => $this->clientUser()->id,
            'subject' => 'Demande de test',
            'status' => 'open',
            'priority' => 'medium',
            'department_id' => $department?->id,
        ], $attributes))->save();

        return $ticket->fresh();
    }

    /** Demande valide telle que le portail l'envoie (pieces jointes deja decodees). */
    protected function portalPayload(array $overrides = []): array
    {
        return array_replace_recursive([
            'external_id' => 'PORTAIL-' . Str::upper(Str::random(10)),
            'submitted_at' => '2026-12-29T10:15:00+00:00',
            'client' => [
                'name' => 'Awa Kone',
                'email' => 'awa' . uniqid() . '@exemple.ci',
                'phone' => null,
                'company' => 'Societe Exemple SARL',
            ],
            'subject' => 'Demande de devis',
            'description' => "Bonjour,\nnous souhaitons un devis.",
        ], $overrides);
    }

}
