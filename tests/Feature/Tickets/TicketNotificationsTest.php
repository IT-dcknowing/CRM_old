<?php

namespace Tests\Feature\Tickets;

use App\Mail\Tickets\TicketClientMail;
use App\Models\Ticket;
use App\Models\TicketNotification;
use App\Notifications\NewTicket;
use App\Notifications\TicketAgent;
use App\Services\Tickets\ApiKeyManager;
use App\Services\Tickets\TicketAttachmentStore;
use App\Services\Tickets\TicketClientNotifier;
use App\Services\Tickets\TicketIntakeService;
use App\Services\Tickets\TicketWorkflowService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Tests\Feature\Tickets\Concerns\TicketFixtures;
use Tests\TestCase;

/**
 * Notifications du module (paragraphe 9, RG18) : e-mails au client a chaque
 * etape, relances en cas d'echec, notifications internes.
 */
class TicketNotificationsTest extends TestCase
{

    use DatabaseTransactions;
    use TicketFixtures;

    private TicketClientNotifier $notifier;

    private TicketWorkflowService $workflow;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpTicketFixtures();
        Mail::fake();
        Notification::fake();
        Storage::fake(config('filesystems.default'));
        $this->notifier = app(TicketClientNotifier::class);
        $this->workflow = app(TicketWorkflowService::class);

        DB::table('module_settings')->where('company_id', $this->company->id)
            ->where('module_name', 'tickets')->whereIn('type', ['admin', 'employee'])
            ->update(['status' => 'active']);
    }

    // --- E-mails au client -------------------------------------------------

    public function test_l_accuse_de_reception_part_avec_la_reference_et_le_lien_de_suivi(): void
    {
        $ticket = $this->receive();

        $ligne = TicketNotification::where('ticket_id', $ticket->id)->firstOrFail();
        $this->assertSame(TicketNotification::EVENT_RECEIVED, $ligne->event);
        $this->assertSame(TicketNotification::STATUS_PENDING, $ligne->status);
        Mail::assertNothingSent();

        $this->notifier->flush();

        Mail::assertSent(TicketClientMail::class, fn (TicketClientMail $mail) => $mail->hasTo($ticket->requester->email)
            && $mail->event === 'received'
            && str_starts_with((string) $mail->trackingUrl, route('ticket-client.access', '')));
        $this->assertSame(TicketNotification::STATUS_SENT, $ligne->fresh()->status);
        $this->assertNotNull($ligne->fresh()->sent_at);
    }

    public function test_l_accuse_de_reception_peut_etre_desactive(): void
    {
        config(['tickets.client_acknowledgment' => false]);

        $ticket = $this->receive();
        $this->notifier->flush();

        $this->assertSame(0, TicketNotification::where('ticket_id', $ticket->id)->count());
        Mail::assertNothingSent();
    }

    public function test_l_appel_du_portail_declenche_l_accuse_de_reception_apres_la_reponse(): void
    {
        [, $key] = app(ApiKeyManager::class)->create('Portail', [], $this->company->id);

        $this->postJson('/api/v1/portal/tickets', $this->portalPayload(), ['Authorization' => 'Bearer ' . $key])
            ->assertStatus(201);

        Mail::assertSent(TicketClientMail::class, fn (TicketClientMail $mail) => $mail->event === 'received');
    }

    public function test_chaque_etape_communicable_produit_son_e_mail(): void
    {
        $support = $this->department('Support');
        $agent = $this->employee($support);
        $ticket = $this->receive(['service' => $this->service('support', $support)->code]);

        $this->workflow->takeCharge($ticket, $agent);
        $this->workflow->changeStatus($ticket->fresh(), 'pending', $agent, '<p>Merci de nous envoyer votre Kbis.</p>');
        $this->workflow->changeStatus($ticket->fresh(), 'in_progress', $agent);
        $this->workflow->replyToClient($ticket->fresh(), $agent, 'Voici notre proposition.');
        $this->workflow->changeStatus($ticket->fresh(), 'resolved', $agent);
        $this->workflow->changeStatus($ticket->fresh(), 'closed', $agent);
        $this->notifier->flush();

        $this->assertSame(
            ['received', 'taken', 'pending', 'status', 'reply', 'resolved', 'closed'],
            TicketNotification::where('ticket_id', $ticket->id)->orderBy('id')->pluck('event')->all()
        );
        Mail::assertSent(TicketClientMail::class, 7);
        Mail::assertSent(TicketClientMail::class, fn (TicketClientMail $mail) => $mail->event === 'pending' && $mail->reply !== null);
    }

    public function test_un_changement_non_communique_ne_part_pas(): void
    {
        $ticket = $this->receive();

        $this->workflow->changeStatus($ticket, 'todo', $this->admin);
        $this->workflow->changeStatus($ticket->fresh(), 'pending', $this->admin, null, false);
        $this->notifier->flush();

        $this->assertSame(['received'], TicketNotification::where('ticket_id', $ticket->id)->pluck('event')->all());
    }

    public function test_les_notes_internes_ne_declenchent_aucun_e_mail(): void
    {
        $ticket = $this->receive();

        $this->workflow->addNote($ticket, $this->admin, 'Note interne');
        $this->notifier->flush();

        $this->assertSame(['received'], TicketNotification::where('ticket_id', $ticket->id)->pluck('event')->all());
    }

    public function test_l_e_mail_de_reponse_reprend_le_message_et_annonce_les_documents(): void
    {
        $ticket = $this->receive(['application' => 'TaxFlow']);
        // Le message arrive du controleur deja echappe (TicketController::html)
        $reply = $this->workflow->replyToClient($ticket, $this->admin, nl2br(e("Bonjour,\nvoici le devis <b>signé</b>."), false));
        app(TicketAttachmentStore::class)->storeContent($reply, 'devis.pdf', '%PDF-1.4 devis signe', 'application/pdf', $this->admin->id, true);
        app(TicketAttachmentStore::class)->storeContent($reply, 'interne.pdf', '%PDF-1.4 document interne', 'application/pdf', $this->admin->id, false);

        $mail = $this->notifier->mail($ticket->fresh(), 'reply', $reply->fresh()->load(['files' => fn ($q) => $q->where('visible_to_client', true)]));
        $html = $mail->render();

        $this->assertStringContainsString($ticket->reference, $html);
        $this->assertStringContainsString('TaxFlow', $html);
        $this->assertStringContainsString('voici le devis &lt;b&gt;signé&lt;/b&gt;', $html);
        $this->assertStringContainsString('Un document est disponible', $html);
        $this->assertStringContainsString((string) $mail->trackingUrl, $html);
        $this->assertStringNotContainsString('interne.pdf', $html);
    }

    // --- Echecs et relances -----------------------------------------------

    public function test_un_echec_d_envoi_programme_une_nouvelle_tentative_sans_bloquer_le_ticket(): void
    {
        $ticket = $this->receive();
        $this->failMails();

        $this->notifier->flush();

        $ligne = TicketNotification::where('ticket_id', $ticket->id)->firstOrFail();
        $this->assertSame(TicketNotification::STATUS_RETRYING, $ligne->status);
        $this->assertSame(1, $ligne->attempts);
        $this->assertSame('SMTP indisponible', $ligne->last_error);
        $this->assertEqualsWithDelta(now()->addMinutes(5)->timestamp, $ligne->next_attempt_at->timestamp, 5);
        $this->assertNotNull(Ticket::withoutGlobalScopes()->find($ticket->id));
    }

    public function test_apres_la_derniere_tentative_l_envoi_est_abandonne(): void
    {
        $ticket = $this->receive();
        $this->failMails();
        $ligne = TicketNotification::where('ticket_id', $ticket->id)->firstOrFail();

        for ($i = 0; $i < 6; $i++) {
            DB::table('ticket_notifications')->where('id', $ligne->id)->update(['next_attempt_at' => now()->subMinute()]);
            $this->notifier->retryDue();
        }

        $ligne->refresh();
        $this->assertSame(TicketNotification::STATUS_FAILED, $ligne->status);
        $this->assertSame(6, $ligne->attempts);
        $this->assertNull($ligne->next_attempt_at);
    }

    public function test_la_commande_relance_les_envois_echus_et_pas_les_autres(): void
    {
        $echu = $this->receive();
        $futur = $this->receive();
        TicketNotification::where('ticket_id', $echu->id)->update(['status' => 'retrying', 'attempts' => 1, 'next_attempt_at' => now()->subMinute()]);
        TicketNotification::where('ticket_id', $futur->id)->update(['status' => 'retrying', 'attempts' => 1, 'next_attempt_at' => now()->addHour()]);

        $this->artisan('tickets:retry-notifications')->expectsOutputToContain('E-mails envoyes : 1')->assertSuccessful();

        $this->assertSame('sent', TicketNotification::where('ticket_id', $echu->id)->value('status'));
        $this->assertSame('retrying', TicketNotification::where('ticket_id', $futur->id)->value('status'));
    }

    public function test_un_e_mail_deja_envoye_n_est_jamais_renvoye_automatiquement(): void
    {
        $ticket = $this->receive();
        $this->notifier->flush();
        $id = TicketNotification::where('ticket_id', $ticket->id)->value('id');

        $this->assertFalse($this->notifier->deliver($id));
        $this->notifier->retryDue();

        Mail::assertSent(TicketClientMail::class, 1);
    }

    public function test_la_fiche_ticket_montre_les_e_mails_et_permet_le_renvoi(): void
    {
        $ticket = $this->receive();
        TicketNotification::where('ticket_id', $ticket->id)->update(['status' => 'failed', 'attempts' => 6, 'last_error' => 'Boite pleine']);
        $id = TicketNotification::where('ticket_id', $ticket->id)->value('id');

        $this->actingAs($this->admin)->get(route('tickets.show', $ticket->ticket_number))
            ->assertOk()
            ->assertSee(__('tickets.clientEmails.title'))
            ->assertSee(__('tickets.clientEmails.statuses.failed'))
            ->assertSee('Boite pleine');

        $this->postJson(route('tickets.notifications.resend', $id))->assertOk()->assertJsonPath('status', 'success');
        $this->assertSame('sent', TicketNotification::find($id)->status);
    }

    // --- Notifications internes -------------------------------------------

    public function test_un_nouveau_ticket_previent_les_membres_du_departement(): void
    {
        $support = $this->department('Support');
        $membre = $this->employee($support);
        $autre = $this->employee($this->department('Comptabilite'));
        $service = $this->service('support', $support);

        $this->receive(['service' => $service->code]);

        Notification::assertSentTo($membre, NewTicket::class);
        Notification::assertNotSentTo($autre, NewTicket::class);
        Notification::assertNotSentTo($this->admin, NewTicket::class);
    }

    public function test_un_ticket_a_orienter_previent_l_admin_et_la_direction(): void
    {
        $directeur = $this->director();
        $simple = $this->employee($this->department('Support'));

        $this->receive(['service' => 'service_inconnu']);

        Notification::assertSentTo($this->admin, NewTicket::class);
        Notification::assertSentTo($directeur, NewTicket::class);
        Notification::assertNotSentTo($simple, NewTicket::class);
    }

    public function test_une_attribution_previent_le_collaborateur_mais_pas_l_auteur(): void
    {
        $support = $this->department('Support');
        $agent = $this->employee($support);
        $ticket = $this->ticket($support);

        $this->workflow->assignAgent($ticket, $agent, $this->admin);
        $this->workflow->takeCharge($ticket->fresh(), $agent);

        Notification::assertSentToTimes($agent, TicketAgent::class, 1);
    }

    // --- Outils -----------------------------------------------------------

    private function receive(array $overrides = []): Ticket
    {
        return app(TicketIntakeService::class)->receive($this->apiClient(), $this->portalPayload($overrides))['ticket']->fresh();
    }

    /** Le serveur de messagerie refuse tout envoi. */
    private function failMails(): void
    {
        Mail::shouldReceive('to')->andThrow(new \RuntimeException('SMTP indisponible'));
    }

}
