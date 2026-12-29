<?php

namespace App\Services\Tickets;

use App\Models\ClientDetails;
use App\Models\Role;
use App\Models\User;
use App\Traits\UniversalSearchTrait;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * Retrouve ou cree le client a l'origine d'une demande du portail
 * (paragraphe 3.2, RG03).
 *
 * Ordre de recherche :
 * 1. l'e-mail, unique dans users : correspondance fiable, le compte est
 *    reutilise ;
 * 2. l'identifiant client du portail (client_details.portal_client_id) ;
 * 3. sinon un nouveau client est cree. Si un autre client a le meme numero de
 *    telephone, la nouvelle fiche est signalee comme doublon potentiel
 *    (possible_duplicate_of), jamais fusionnee : une correspondance incertaine
 *    ne doit pas provoquer de fusion automatique.
 *
 * Un e-mail qui appartient a un utilisateur interne (employe, admin) est
 * reutilise tel quel, faute de pouvoir creer un second compte avec la meme
 * adresse ; un avertissement est renvoye pour l'historique du ticket.
 *
 * Le client cree n'a pas acces a l'administration (login desactive, mot de
 * passe aleatoire inconnu de tous) : il suit ses demandes depuis l'espace
 * client, par lien personnel. Aucun e-mail d'invitation n'est envoye :
 * UserObserver ne le fait que pour un utilisateur connecte qui saisit un mot
 * de passe.
 */
class ClientResolver
{

    use UniversalSearchTrait;

    const WARNING_INTERNAL_USER = 'internal_user_email';
    const WARNING_POSSIBLE_DUPLICATE = 'possible_duplicate';

    /**
     * @param array{name: string, email: string, phone?: ?string, company?: ?string, external_client_id?: ?string} $client
     * @return array{user: User, created: bool, warnings: string[], possible_duplicate_of: ?int}
     */
    public function resolve(array $client, int $companyId): array
    {
        $email = Str::lower(trim($client['email']));
        $externalId = isset($client['external_client_id']) ? trim((string) $client['external_client_id']) : null;
        $externalId = $externalId === '' ? null : $externalId;

        $user = User::withoutGlobalScopes()->where('email', $email)->first();

        if (!$user && $externalId) {
            $userId = ClientDetails::withoutGlobalScopes()->where('portal_client_id', $externalId)->value('user_id');
            $user = $userId ? User::withoutGlobalScopes()->find($userId) : null;
        }

        if ($user) {
            $warnings = [];

            if ($user->roles()->where('name', 'client')->exists()) {
                $this->completeClientDetails($user, $client, $externalId, $companyId);
            }
            else {
                $warnings[] = self::WARNING_INTERNAL_USER;
            }

            return ['user' => $user, 'created' => false, 'warnings' => $warnings, 'possible_duplicate_of' => null];
        }

        $duplicateOf = $this->clientWithSamePhone($client['phone'] ?? null);
        $user = $this->createClient($client, $email, $externalId, $duplicateOf, $companyId);

        return [
            'user' => $user,
            'created' => true,
            'warnings' => $duplicateOf ? [self::WARNING_POSSIBLE_DUPLICATE] : [],
            'possible_duplicate_of' => $duplicateOf,
        ];
    }

    private function createClient(array $client, string $email, ?string $externalId, ?int $duplicateOf, int $companyId): User
    {
        $user = new User();
        $user->forceFill([
            'company_id' => $companyId,
            'name' => trim($client['name']),
            'email' => $email,
            'mobile' => $client['phone'] ?? null,
            'password' => Hash::make(Str::random(40)),
            'login' => 'disable',
            'status' => 'active',
            'email_notifications' => 0,
            'locale' => 'fr',
        ]);
        $user->save();

        $details = new ClientDetails();
        $details->forceFill([
            'company_id' => $companyId,
            'user_id' => $user->id,
            'company_name' => $client['company'] ?? null,
            'portal_client_id' => $externalId,
            'possible_duplicate_of' => $duplicateOf,
        ]);
        $details->save();

        $role = Role::withoutGlobalScopes()->where('name', 'client')->where('company_id', $companyId)->first();

        if ($role) {
            $user->roles()->attach($role->id);
            $user->assignUserRolePermission($role->id);
        }

        $this->logSearchEntry($user->id, $user->name, 'clients.show', 'client', $companyId);
        $this->logSearchEntry($user->id, $user->email, 'clients.show', 'client', $companyId);

        if ($details->company_name) {
            $this->logSearchEntry($user->id, $details->company_name, 'clients.show', 'client', $companyId);
        }

        return $user;
    }

    /** Complete une fiche existante sans jamais ecraser ce qui est deja renseigne. */
    private function completeClientDetails(User $user, array $client, ?string $externalId, int $companyId): void
    {
        $details = ClientDetails::withoutGlobalScopes()->where('user_id', $user->id)->first();

        if (!$details) {
            $details = new ClientDetails();
            $details->forceFill(['company_id' => $user->company_id ?? $companyId, 'user_id' => $user->id]);
        }

        if (!$details->portal_client_id && $externalId) {
            $details->portal_client_id = $externalId;
        }

        if (!$details->company_name && !empty($client['company'])) {
            $details->company_name = $client['company'];
        }

        if ($details->isDirty() || !$details->exists) {
            $details->save();
        }
    }

    /** Client existant dont le telephone a les memes 8 derniers chiffres, s'il y en a un. */
    private function clientWithSamePhone(?string $phone): ?int
    {
        $digits = preg_replace('/\D+/', '', (string) $phone);

        if (strlen($digits) < 8) {
            return null;
        }

        $suffix = substr($digits, -8);
        $match = null;

        // Comparaison en PHP sur les seuls chiffres : les numeros sont saisis
        // avec ou sans espaces, points, indicatif... et REGEXP_REPLACE n'existe
        // pas sur toutes les versions de MySQL / MariaDB.
        User::withoutGlobalScopes()
            ->whereHas('roles', fn ($q) => $q->where('name', 'client'))
            ->whereNotNull('mobile')
            ->where('mobile', '!=', '')
            ->select(['id', 'mobile'])
            ->orderBy('id')
            ->chunk(500, function ($candidates) use ($suffix, &$match) {
                $match = $candidates->first(
                    fn ($candidate) => str_ends_with(preg_replace('/\D+/', '', (string) $candidate->mobile), $suffix)
                );

                return $match === null;
            });

        return $match?->id;
    }

}
