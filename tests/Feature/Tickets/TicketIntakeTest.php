<?php

namespace Tests\Feature\Tickets;

use App\Events\Tickets\TicketReceived;
use App\Models\ClientDetails;
use App\Models\Ticket;
use App\Models\TicketActivity;
use App\Models\TicketFile;
use App\Models\User;
use App\Services\Tickets\ClientResolver;
use App\Services\Tickets\TicketActivityLogger;
use App\Services\Tickets\TicketAttachmentStore;
use App\Services\Tickets\TicketIntakeService;
use App\Services\Tickets\TicketReferenceGenerator;
use App\Services\Tickets\TicketRoutingService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Storage;
use Tests\Feature\Tickets\Concerns\TicketFixtures;
use Tests\TestCase;

/**
 * Reception des demandes du Portail Clients (paragraphes 3 et 11, RG01 a RG05,
 * RG19 ; scenarios de recette 2 a 5 et 15).
 */
class TicketIntakeTest extends TestCase
{

    use DatabaseTransactions;
    use TicketFixtures;

    private TicketIntakeService $intake;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpTicketFixtures();
        $this->intake = app(TicketIntakeService::class);
        Event::fake([TicketReceived::class]);
    }

    public function test_une_premiere_demande_cree_le_client_et_le_ticket(): void
    {
        $api = $this->apiClient();
        $payload = $this->portalPayload(['description' => "Bonjour <script>alert(1)</script>\nmerci"]);

        $result = $this->intake->receive($api, $payload);
        $ticket = $result['ticket'];

        $this->assertSame(TicketIntakeService::CREATED, $result['outcome']);
        $this->assertMatchesRegularExpression('/^TCK-\d{4}-\d{4,}$/', $ticket->reference);
        $this->assertSame('open', $ticket->status);
        $this->assertSame('portal', $ticket->source);
        $this->assertSame($payload['external_id'], $ticket->external_reference);
        $this->assertSame('Portail Clients', DB::table('ticket_channels')->where('id', $ticket->channel_id)->value('channel_name'));
        $this->assertSame('2026-12-29T10:15:00+00:00', $ticket->metadata['submitted_at']);

        // Client cree, sans acces a l'administration.
        $client = User::withoutGlobalScopes()->find($ticket->user_id);
        $this->assertSame($payload['client']['email'], $client->email);
        $this->assertSame('disable', $client->login);
        $this->assertTrue($client->roles->pluck('name')->contains('client'));
        $this->assertSame('Societe Exemple SARL', ClientDetails::withoutGlobalScopes()->where('user_id', $client->id)->value('company_name'));

        // Demande initiale : premiere reponse, texte echappe.
        $demande = $ticket->reply()->first();
        $this->assertSame('reply', $demande->type);
        $this->assertStringContainsString('&lt;script&gt;', $demande->message);
        $this->assertStringNotContainsString('<script>', $demande->message);

        // Historique : action du portail, attribuee au demandeur.
        $creation = TicketActivity::where('ticket_id', $ticket->id)->where('type', 'create')->first();
        $this->assertSame('portal', $creation->change_details['by']);
        $this->assertTrue($creation->change_details['client_created']);

        Event::assertDispatched(TicketReceived::class, fn ($e) => $e->ticket->is($ticket));
    }

    public function test_le_service_demande_oriente_vers_son_departement(): void
    {
        $digital = $this->department('Transformation Digitale');
        $this->employee($digital);
        $service = $this->service('abonnement', $digital);

        $parCode = $this->intake->receive($this->apiClient(), $this->portalPayload(['service' => $service->code]))['ticket'];
        $parLibelle = $this->intake->receive($this->apiClient(), $this->portalPayload(['service' => '  SERVICE abonnement ']))['ticket'];

        $this->assertSame($digital->id, (int) $parCode->department_id);
        $this->assertSame($service->id, (int) $parCode->service_id);
        $this->assertSame($digital->id, (int) $parLibelle->department_id);
        $this->assertNotContains($parCode->id, Ticket::withoutGlobalScopes()->toOrient()->pluck('id')->all());
    }

    public function test_un_service_inconnu_laisse_le_ticket_a_orienter(): void
    {
        $result = $this->intake->receive($this->apiClient(), $this->portalPayload(['service' => 'service_qui_n_existe_pas']));
        $ticket = $result['ticket'];

        $this->assertNull($ticket->department_id);
        $this->assertSame('service_qui_n_existe_pas', $ticket->metadata['service_saisi']);
        $this->assertContains('unknown_service', $result['warnings']);
        $this->assertContains($ticket->id, Ticket::withoutGlobalScopes()->toOrient()->pluck('id')->all());
    }

    public function test_la_nature_de_la_demande_est_reconnue_par_son_code(): void
    {
        $typeId = DB::table('ticket_types')->insertGetId(['type' => 'Demande de devis test', 'code' => 'devis_test_' . uniqid()]);
        $code = DB::table('ticket_types')->where('id', $typeId)->value('code');

        $ticket = $this->intake->receive($this->apiClient(), $this->portalPayload(['request_type' => $code]))['ticket'];

        $this->assertSame($typeId, (int) $ticket->type_id);
    }

    public function test_un_client_existant_est_reconnu_par_son_email(): void
    {
        $existant = $this->clientUser('fidele' . uniqid() . '@exemple.ci');
        $avant = User::withoutGlobalScopes()->count();

        $ticket = $this->intake->receive($this->apiClient(), $this->portalPayload([
            'client' => ['email' => '  ' . strtoupper($existant->email) . ' ', 'external_client_id' => 'CLI-77'],
        ]))['ticket'];

        $this->assertSame($existant->id, (int) $ticket->user_id);
        $this->assertSame($avant, User::withoutGlobalScopes()->count());
        // La fiche est completee, jamais ecrasee.
        $details = ClientDetails::withoutGlobalScopes()->where('user_id', $existant->id)->first();
        $this->assertSame('CLI-77', $details->portal_client_id);
        $this->assertSame('Entreprise Existante', $details->company_name);
    }

    public function test_un_client_existant_est_reconnu_par_son_identifiant_portail(): void
    {
        $existant = $this->clientUser();
        DB::table('client_details')->where('user_id', $existant->id)->update(['portal_client_id' => 'CLI-1234']);

        $ticket = $this->intake->receive($this->apiClient(), $this->portalPayload([
            'client' => ['email' => 'nouvelle.adresse' . uniqid() . '@exemple.ci', 'external_client_id' => 'CLI-1234'],
        ]))['ticket'];

        $this->assertSame($existant->id, (int) $ticket->user_id);
    }

    public function test_un_meme_telephone_signale_un_doublon_potentiel_sans_fusionner(): void
    {
        $existant = $this->clientUser(null, '+225 07 00 11 22 33');

        $result = $this->intake->receive($this->apiClient(), $this->portalPayload([
            'client' => ['email' => 'autre' . uniqid() . '@exemple.ci', 'phone' => '0700112233'],
        ]));

        $this->assertNotSame($existant->id, (int) $result['ticket']->user_id);
        $this->assertContains(ClientResolver::WARNING_POSSIBLE_DUPLICATE, $result['warnings']);
        $this->assertSame($existant->id, (int) ClientDetails::withoutGlobalScopes()
            ->where('user_id', $result['ticket']->user_id)->value('possible_duplicate_of'));
    }

    public function test_l_email_d_un_collaborateur_est_reutilise_avec_un_avertissement(): void
    {
        $collaborateur = $this->employee(null);

        $result = $this->intake->receive($this->apiClient(), $this->portalPayload(['client' => ['email' => $collaborateur->email]]));

        $this->assertSame($collaborateur->id, (int) $result['ticket']->user_id);
        $this->assertContains(ClientResolver::WARNING_INTERNAL_USER, $result['warnings']);
        $this->assertFalse($collaborateur->fresh()->roles->pluck('name')->contains('client'));
    }

    public function test_une_demande_renvoyee_ne_cree_pas_de_second_ticket(): void
    {
        $api = $this->apiClient();
        $payload = $this->portalPayload();

        $premier = $this->intake->receive($api, $payload);
        $avant = Ticket::withoutGlobalScopes()->count();

        // Renvoi technique : seule la date de soumission a change.
        $renvoi = $this->intake->receive($api, array_merge($payload, ['submitted_at' => '2026-12-29T10:20:00+00:00']));

        $this->assertSame(TicketIntakeService::DUPLICATE, $renvoi['outcome']);
        $this->assertTrue($renvoi['ticket']->is($premier['ticket']));
        $this->assertSame($avant, Ticket::withoutGlobalScopes()->count());
        Event::assertDispatchedTimes(TicketReceived::class, 1);
    }

    public function test_un_meme_identifiant_avec_un_autre_contenu_est_un_conflit(): void
    {
        $api = $this->apiClient();
        $payload = $this->portalPayload();
        $this->intake->receive($api, $payload);

        $conflit = $this->intake->receive($api, array_merge($payload, ['subject' => 'Tout autre chose']));

        $this->assertSame(TicketIntakeService::CONFLICT, $conflit['outcome']);
        $this->assertSame('Demande de devis', $conflit['ticket']->fresh()->subject);
    }

    public function test_le_meme_identifiant_venant_d_un_autre_client_api_est_une_autre_demande(): void
    {
        $payload = $this->portalPayload();

        $a = $this->intake->receive($this->apiClient(), $payload);
        $b = $this->intake->receive($this->apiClient(), $payload);

        $this->assertSame(TicketIntakeService::CREATED, $b['outcome']);
        $this->assertFalse($a['ticket']->is($b['ticket']));
    }

    public function test_deux_envois_simultanes_ne_creent_qu_un_ticket(): void
    {
        $api = $this->apiClient();
        $payload = $this->portalPayload();
        $this->intake->receive($api, $payload);

        // Simule la course : le second envoi ne voit pas le premier ticket lors
        // de sa verification, et se heurte a l'index unique a l'insertion.
        $course = new class(
            app(ClientResolver::class), app(TicketRoutingService::class), app(TicketReferenceGenerator::class),
            app(TicketAttachmentStore::class), app(TicketActivityLogger::class)
        ) extends TicketIntakeService {
            private int $appels = 0;

            public function findExisting($apiClient, string $externalId): ?Ticket
            {
                return $this->appels++ === 0 ? null : parent::findExisting($apiClient, $externalId);
            }
        };

        $avant = Ticket::withoutGlobalScopes()->count();
        $result = $course->receive($api, $payload);

        $this->assertSame(TicketIntakeService::DUPLICATE, $result['outcome']);
        $this->assertSame($avant, Ticket::withoutGlobalScopes()->count());
    }

    public function test_les_references_se_suivent(): void
    {
        $api = $this->apiClient();

        $a = $this->intake->receive($api, $this->portalPayload())['ticket'];
        $b = $this->intake->receive($api, $this->portalPayload())['ticket'];

        $numero = fn (Ticket $t) => (int) substr($t->reference, strrpos($t->reference, '-') + 1);
        $this->assertSame($numero($a) + 1, $numero($b));
        $this->assertSame((int) $a->ticket_number + 1, (int) $b->ticket_number);
    }

    public function test_les_pieces_jointes_sont_enregistrees_et_visibles_du_client(): void
    {
        Storage::fake(config('filesystems.default'));
        $pdf = "%PDF-1.4\n1 0 obj<<>>endobj\ntrailer<<>>\n%%EOF";

        $ticket = $this->intake->receive($this->apiClient(), $this->portalPayload([
            'attachments' => [['filename' => '../../cahier des charges.pdf', 'mime_type' => 'application/pdf', 'content' => $pdf]],
        ]))['ticket'];

        $fichier = TicketFile::where('ticket_reply_id', $ticket->reply()->first()->id)->first();

        $this->assertNotNull($fichier);
        $this->assertSame('cahier des charges.pdf', $fichier->filename);
        $this->assertTrue($fichier->visible_to_client);
        $this->assertSame(strlen($pdf), (int) $fichier->size);
        Storage::disk(config('filesystems.default'))->assertExists(TicketFile::FILE_PATH . '/' . $fichier->ticket_reply_id . '/' . $fichier->hashname);
    }

}
