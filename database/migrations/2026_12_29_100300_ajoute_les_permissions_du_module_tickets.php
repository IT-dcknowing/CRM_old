<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Deux permissions propres au module Tickets du Portail Clients.
 *
 * - reply_ticket_client : envoyer une reponse au client (e-mail et espace
 *   client). Le cahier des charges (paragraphe 10.4) en fait un droit
 *   distinct : un collaborateur peut traiter un ticket et ajouter des notes
 *   internes sans etre autorise a ecrire au client.
 * - manage_ticket_settings : services et departements, natures de demande,
 *   cles API, duree de validite des liens. Les cles API ouvrent l'acces a
 *   l'API : ce droit est reserve a l'administrateur, comme les autres
 *   reglages techniques (voir 2026_09_09_100000_eleve_les_roles_dg_et_dga...).
 *
 * La visibilite des tickets n'a pas besoin de nouvelle permission :
 * view_tickets « all » (admin, DG, DGA) donne tous les tickets ; tout autre
 * niveau donne les tickets du departement de l'utilisateur et ceux qui lui
 * sont attribues ; « none » ne donne rien.
 *
 * Niveaux initiaux, ajustables ensuite dans Parametres > Roles et permissions.
 * Les roles stagiaires n'ecrivent pas au client par defaut. Le role client
 * n'a aucun droit : le client n'accede jamais a l'administration.
 *
 * Rappel : User::permission() lit user_permissions, pas permission_role. Les
 * deux tables sont donc alimentees : le role pour les futurs comptes, les
 * utilisateurs existants directement, selon leur role effectif (meme regle
 * que la commande sync-user-permissions).
 */
return new class extends Migration
{

    /** permission => [libelle, niveaux autorises, [role => niveau]]. */
    private array $permissions = [
        'reply_ticket_client' => [
            'Reply To Ticket Client',
            '{"all":4, "none":5}',
            [
                'admin' => 'all', 'dg-dck' => 'all', 'dga-dck' => 'all', 'employee' => 'all',
                'empyohou' => 'all', 'apporteurs' => 'all',
                'employee-stagiaires' => 'none', 'stagiaires-it' => 'none',
            ],
        ],
        'manage_ticket_settings' => [
            'Manage Ticket Settings',
            '{"all":4, "none":5}',
            ['admin' => 'all'],
        ],
    ];

    public function up(): void
    {
        $moduleId = DB::table('modules')->where('module_name', 'tickets')->value('id');

        if (!$moduleId) {
            return;
        }

        $niveaux = DB::table('permission_types')->pluck('id', 'name');
        $now = now();

        DB::transaction(function () use ($moduleId, $niveaux, $now) {
            foreach ($this->permissions as $nom => [$libelle, $autorises, $parRole]) {
                if (DB::table('permissions')->where('name', $nom)->exists()) {
                    continue;
                }

                $permissionId = DB::table('permissions')->insertGetId([
                    'name' => $nom,
                    'display_name' => $libelle,
                    'module_id' => $moduleId,
                    'is_custom' => 1,
                    'allowed_permissions' => $autorises,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);

                $roles = DB::table('roles')->where('name', '!=', 'client')->get(['id', 'name']);

                // Gabarit de chaque role interne, dont heriteront les futurs comptes.
                DB::table('permission_role')->insert($roles->map(fn ($role) => [
                    'permission_id' => $permissionId,
                    'role_id' => $role->id,
                    'permission_type_id' => $niveaux[$parRole[$role->name] ?? 'none'],
                ])->all());

                // Utilisateurs existants : niveau de leur role effectif.
                $niveauParUtilisateur = [];

                foreach ($this->roleEffectifParUtilisateur() as $userId => $nomRole) {
                    if ($nomRole !== 'client') {
                        $niveauParUtilisateur[$userId] = $niveaux[$parRole[$nomRole] ?? 'none'];
                    }
                }

                foreach (array_chunk($niveauParUtilisateur, 500, true) as $paquet) {
                    DB::table('user_permissions')->insert(collect($paquet)->map(fn ($niveau, $userId) => [
                        'user_id' => $userId,
                        'permission_id' => $permissionId,
                        'permission_type_id' => $niveau,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ])->values()->all());
                }
            }
        });
    }

    /**
     * user_id => nom du role dont l'utilisateur tient ses permissions.
     *
     * Meme regle que la commande sync-user-permissions : avec plusieurs roles,
     * c'est le premier role autre que « employee » (un stagiaire a les roles
     * employee et employee-stagiaires : ses droits sont ceux de
     * employee-stagiaires) ; avec un seul role, c'est celui-la.
     */
    private function roleEffectifParUtilisateur(): array
    {
        return DB::table('role_user')
            ->join('roles', 'roles.id', '=', 'role_user.role_id')
            ->orderBy('roles.id')
            ->get(['role_user.user_id', 'roles.name'])
            ->groupBy('user_id')
            ->map(function ($lignes) {
                $noms = $lignes->pluck('name');

                return $noms->count() > 1 ? $noms->first(fn ($nom) => $nom !== 'employee') : $noms->first();
            })
            ->all();
    }

    public function down(): void
    {
        $permissionIds = DB::table('permissions')->whereIn('name', array_keys($this->permissions))->pluck('id');

        if ($permissionIds->isEmpty()) {
            return;
        }

        DB::transaction(function () use ($permissionIds) {
            DB::table('user_permissions')->whereIn('permission_id', $permissionIds)->delete();
            DB::table('permission_role')->whereIn('permission_id', $permissionIds)->delete();
            DB::table('permissions')->whereIn('id', $permissionIds)->delete();
        });
    }

};
