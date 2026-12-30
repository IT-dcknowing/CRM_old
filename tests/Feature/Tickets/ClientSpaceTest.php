<?php

namespace Tests\Feature\Tickets;

use App\Events\Tickets\TicketAssigned;
use App\Events\Tickets\TicketReceived;
use App\Events\Tickets\TicketRepliedToClient;
use App\Events\Tickets\TicketStatusChanged;
use App\Events\Tickets\TicketTransferred;
use App\Http\Middleware\ClientSpace\AuthenticateTicketClient;
use App\Mail\Tickets\ClientAccessLinkMail;
use App\Helper\Files;
use App\Models\ClientAccessToken;
use App\Models\TicketFile;
use App\Models\Ticket;
use App\Models\User;
use App\Services\Tickets\ClientAccessLinks;
use App\Services\Tickets\TicketAttachmentStore;
use App\Services\Tickets\TicketIntakeService;
use App\Services\Tickets\TicketWorkflowService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Tests\Feature\Tickets\Concerns\TicketFixtures;
use Tests\TestCase;

/**
 * Espace de suivi du client par lien personnel (paragraphe 8, RG10, RG11,
 * RG13 a RG15 ; scenarios de recette « ouverture du lien personnel »).
 */
class ClientSpaceTest extends TestCase
{

    use DatabaseTransactions;
    use TicketFixtures;

    private ClientAccessLinks $links;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpTicketFixtures();
        Event::fake([TicketReceived::class, TicketStatusChanged::class, TicketAssigned::class, TicketTransferred::class, TicketRepliedToClient::class]);
        Storage::fake(config('filesystems.default'));
        Mail::fake();
        $this->links = app(ClientAccessLinks::class);

        DB::table('module_settings')->where('company_id', $this->company->id)
            ->where('module_name', 'tickets')->whereIn('type', ['admin', 'employee'])
            ->update(['status' => 'active']);
    }

    // --- Liens -----------------------------------------------------------

    public function test_le_lien_ne_stocke_que_l_empreinte_du_jeton(): void
    {
        $client = $this->portalTicket()->requester;

        $url = $this->links->issue($client);
        $token = basename($url);

        $this->assertMatchesRegularExpression('/^[A-Za-z0-9]{64}$/', $token);
        $this->assertSame(0, ClientAccessToken::where('token_hash', $token)->count());
        $access = ClientAccessToken::where('token_hash', hash('sha256', $token))->firstOrFail();
        $this->assertSame($client->id, (int) $access->user_id);
        $this->assertEqualsWithDelta(now()->addDays(90)->timestamp, $access->expires_at->timestamp, 5);
    }

    public function test_la_duree_de_validite_est_configurable(): void
    {
        config(['tickets.client_link_days' => 7]);
        $client = $this->portalTicket()->requester;

        $this->links->issue($client);

        $this->assertEqualsWithDelta(now()->addDays(7)->timestamp, ClientAccessToken::where('user_id', $client->id)->value('expires_at')->timestamp, 5);
    }

    public function test_un_lien_valide_ouvre_l_espace_sans_connecter_le_client_a_l_administration(): void
    {
        $ticket = $this->portalTicket();

        $this->get($this->links->issue($ticket->requester))
            ->assertRedirect(route('ticket-client.dashboard'));

        $this->assertGuest();
        $this->assertSame($ticket->user_id, session(AuthenticateTicketClient::SESSION_KEY)['user_id']);
        $this->assertNotNull(ClientAccessToken::where('user_id', $ticket->user_id)->value('last_used_at'));

        $this->get(route('ticket-client.dashboard'))
            ->assertOk()
            ->assertHeader('X-Robots-Tag', 'noindex, nofollow')
            ->assertSee($ticket->reference)
            ->assertSee($ticket->subject);

        // L'administration reste fermee
        $this->get(route('dashboard'))->assertRedirect(route('login'));
    }

    public function test_un_lien_inconnu_expire_ou_revoque_est_refuse(): void
    {
        $client = $this->portalTicket()->requester;

        $this->get(route('ticket-client.access', str_repeat('a', 64)))->assertNotFound()->assertSee(__('ticket-client.invalid.title'));

        $expire = basename($this->links->issue($client));
        ClientAccessToken::where('user_id', $client->id)->update(['expires_at' => now()->subMinute()]);
        $this->get(route('ticket-client.access', $expire))->assertNotFound();

        $revoque = basename($this->links->issue($client));
        $this->links->revokeAll($client);
        $this->get(route('ticket-client.access', $revoque))->assertNotFound();

        $this->assertNull(session(AuthenticateTicketClient::SESSION_KEY));
    }

    public function test_les_tentatives_repetees_sont_bloquees(): void
    {
        for ($i = 0; $i < 10; $i++) {
            $this->get(route('ticket-client.access', str_repeat('b', 64)))->assertNotFound();
        }

        $this->get(route('ticket-client.access', str_repeat('b', 64)))
            ->assertStatus(429)
            ->assertSee(__('ticket-client.invalid.throttled'));
    }

    public function test_sans_session_l_espace_renvoie_vers_la_demande_de_lien(): void
    {
        $this->get(route('ticket-client.dashboard'))->assertRedirect(route('ticket-client.link.form'));
    }

    public function test_la_revocation_coupe_l_acces_immediatement(): void
    {
        $ticket = $this->portalTicket();
        $this->get($this->links->issue($ticket->requester));
        $this->get(route('ticket-client.dashboard'))->assertOk();

        $this->links->revokeAll($ticket->requester);

        $this->get(route('ticket-client.dashboard'))->assertRedirect(route('ticket-client.link.form'));
        $this->assertNull(session(AuthenticateTicketClient::SESSION_KEY));
    }

    public function test_la_deconnexion_ferme_l_espace(): void
    {
        $ticket = $this->portalTicket();
        $this->get($this->links->issue($ticket->requester));

        $this->post(route('ticket-client.logout'))->assertRedirect(route('ticket-client.link.form'));

        $this->get(route('ticket-client.dashboard'))->assertRedirect(route('ticket-client.link.form'));
    }

    // --- Cloisonnement des donnees --------------------------------------

    public function test_le_client_ne_voit_que_ses_demandes(): void
    {
        $mien = $this->portalTicket();
        $autre = $this->portalTicket(['subject' => 'Demande confidentielle d\'un autre client']);

        $this->openSpace($mien);

        $this->get(route('ticket-client.dashboard'))
            ->assertSee($mien->reference)
            ->assertDontSee($autre->reference)
            ->assertDontSee('Demande confidentielle');
        $this->get(route('ticket-client.show', $autre->reference))->assertNotFound();
    }

    public function test_le_detail_montre_les_reponses_mais_jamais_les_notes_internes(): void
    {
        $ticket = $this->portalTicket(['description' => 'Ma demande initiale', 'application' => 'TaxFlow']);
        $workflow = app(TicketWorkflowService::class);
        $workflow->addNote($ticket, $this->admin, 'NOTE-INTERNE-SECRETE');
        $workflow->replyToClient($ticket, $this->admin, 'Voici notre proposition.');
        $workflow->transferDepartment($ticket, $this->department('Commercial')->id, $this->admin, 'RAISON-INTERNE');

        $this->openSpace($ticket);

        $this->get(route('ticket-client.show', $ticket->reference))
            ->assertOk()
            ->assertSee('Ma demande initiale')
            ->assertSee('TaxFlow')
            ->assertSee('Voici notre proposition.')
            ->assertSee(__('ticket-client.history.created'))
            ->assertSee(__('ticket-client.history.reply'))
            ->assertDontSee('NOTE-INTERNE-SECRETE')
            ->assertDontSee('RAISON-INTERNE')
            ->assertDontSee('Commercial');
    }

    public function test_le_statut_est_formule_pour_le_client(): void
    {
        $ticket = $this->portalTicket();
        app(TicketWorkflowService::class)->changeStatus($ticket, 'pending', $this->admin);

        $this->openSpace($ticket);

        $this->get(route('ticket-client.show', $ticket->reference))
            ->assertSee('En attente de votre retour')
            ->assertSee(__('ticket-client.show.pending_hint'))
            ->assertDontSee('En attente du client');
    }

    public function test_seuls_les_documents_mis_a_disposition_sont_telechargeables(): void
    {
        $ticket = $this->portalTicket();
        $workflow = app(TicketWorkflowService::class);
        $store = app(TicketAttachmentStore::class);

        $reponse = $workflow->replyToClient($ticket, $this->admin, 'Documents joints.');
        $public = $store->storeContent($reponse, 'devis.pdf', '%PDF-1.4 devis', 'application/pdf', $this->admin->id, true);
        $masque = $store->storeContent($reponse, 'brouillon.pdf', '%PDF-1.4 brouillon', 'application/pdf', $this->admin->id, false);
        $note = $workflow->addNote($ticket, $this->admin, 'Piece interne');
        $interne = $store->storeContent($note, 'interne.pdf', '%PDF-1.4 interne', 'application/pdf', $this->admin->id, true);

        $autreTicket = $this->portalTicket();
        $autreReponse = $workflow->replyToClient($autreTicket, $this->admin, 'Pour un autre client.');
        $autre = $store->storeContent($autreReponse, 'autre.pdf', '%PDF-1.4 autre', 'application/pdf', $this->admin->id, true);

        $this->openSpace($ticket);

        $this->get(route('ticket-client.dashboard'))->assertSee('devis.pdf')->assertDontSee('brouillon.pdf')->assertDontSee('interne.pdf');
        // Le telechargement lit le disque local reel (download_local_s3), pas le disque simule
        $chemin = Files::UPLOAD_FOLDER . '/' . TicketFile::FILE_PATH . '/' . $public->ticket_reply_id . '/' . $public->hashname;
        @mkdir(dirname($chemin), 0777, true);
        file_put_contents($chemin, '%PDF-1.4 devis');

        try {
            $this->get(route('ticket-client.files.download', $public->id))
                ->assertOk()
                ->assertDownload('devis.pdf');
        } finally {
            // Retire aussi les dossiers crees pour le test (rmdir echoue sans effet s'ils ne sont pas vides)
            @unlink($chemin);
            for ($dossier = dirname($chemin); $dossier !== '.' && $dossier !== ''; $dossier = dirname($dossier)) {
                @rmdir($dossier);
            }
        }

        $this->get(route('ticket-client.files.download', $masque->id))->assertNotFound();
        $this->get(route('ticket-client.files.download', $interne->id))->assertNotFound();
        $this->get(route('ticket-client.files.download', $autre->id))->assertNotFound();
    }

    // --- Demande d'un nouveau lien --------------------------------------

    public function test_un_client_connu_recoit_un_nouveau_lien(): void
    {
        $ticket = $this->portalTicket();

        $this->post(route('ticket-client.link.request'), ['email' => strtoupper($ticket->requester->email)])
            ->assertRedirect(route('ticket-client.link.form'))
            ->assertSessionHas('ticket_client_notice', __('ticket-client.notices.link_requested'));

        Mail::assertSent(ClientAccessLinkMail::class, fn ($mail) => $mail->hasTo($ticket->requester->email)
            && str_starts_with($mail->url, route('ticket-client.access', '')));
        $this->assertSame(1, ClientAccessToken::valid()->where('user_id', $ticket->user_id)->count());
    }

    public function test_l_e_mail_contient_le_lien_et_sa_duree_de_validite(): void
    {
        $client = $this->portalTicket()->requester;
        $url = $this->links->issue($client);

        $html = (new ClientAccessLinkMail($client, $url, 90, 'DC-KNOWING'))->render();

        $this->assertStringContainsString($url, $html);
        $this->assertStringContainsString(e(__('ticket-client.mail.validity', ['days' => 90])), $html);
        $this->assertStringContainsString(e($client->name), $html);
    }

    public function test_une_adresse_inconnue_recoit_la_meme_reponse_sans_e_mail(): void
    {
        $this->post(route('ticket-client.link.request'), ['email' => 'inconnu' . uniqid() . '@exemple.ci'])
            ->assertRedirect(route('ticket-client.link.form'))
            ->assertSessionHas('ticket_client_notice', __('ticket-client.notices.link_requested'));

        // Un collaborateur n'est pas un client : pas de lien non plus
        $this->post(route('ticket-client.link.request'), ['email' => $this->admin->email])
            ->assertSessionHas('ticket_client_notice', __('ticket-client.notices.link_requested'));

        Mail::assertNothingSent();
    }

    public function test_les_demandes_de_lien_sont_limitees(): void
    {
        $ticket = $this->portalTicket();

        for ($i = 0; $i < 5; $i++) {
            $this->post(route('ticket-client.link.request'), ['email' => $ticket->requester->email])
                ->assertSessionHas('ticket_client_notice', __('ticket-client.notices.link_requested'));
        }

        Mail::assertSent(ClientAccessLinkMail::class, 3);
    }

    // --- Actions internes sur la fiche ticket ---------------------------

    public function test_un_collaborateur_autorise_envoie_ou_revoque_les_liens(): void
    {
        $ticket = $this->portalTicket();
        $this->links->issue($ticket->requester);

        $this->actingAs($this->admin)
            ->get(route('tickets.show', $ticket->ticket_number))
            ->assertOk()
            ->assertSee(__('tickets.clientSpace.title'));

        $this->postJson(route('tickets.client_link.send', $ticket->id))->assertOk()->assertJsonPath('status', 'success');
        Mail::assertSent(ClientAccessLinkMail::class, fn ($mail) => $mail->hasTo($ticket->requester->email));
        $this->assertSame(2, ClientAccessToken::valid()->where('user_id', $ticket->user_id)->count());

        $this->postJson(route('tickets.client_link.revoke', $ticket->id))->assertOk();
        $this->assertSame(0, ClientAccessToken::valid()->where('user_id', $ticket->user_id)->count());
    }

    public function test_sans_droit_de_reponse_au_client_les_actions_de_lien_sont_refusees(): void
    {
        $departement = $this->department('Support');
        $ticket = $this->portalTicket();
        $ticket->forceFill(['department_id' => $departement->id])->save();
        $agent = $this->employee($departement, ['reply_ticket_client' => 'none']);

        $this->actingAs($agent)->postJson(route('tickets.client_link.send', $ticket->id))->assertForbidden();
        $this->postJson(route('tickets.client_link.revoke', $ticket->id))->assertForbidden();
        Mail::assertNothingSent();
    }

    // --- Outils -----------------------------------------------------------

    private function portalTicket(array $overrides = []): Ticket
    {
        return app(TicketIntakeService::class)->receive($this->apiClient(), $this->portalPayload($overrides))['ticket']->fresh();
    }

    private function openSpace(Ticket $ticket): void
    {
        $this->get($this->links->issue($ticket->requester))->assertRedirect(route('ticket-client.dashboard'));
    }

}
