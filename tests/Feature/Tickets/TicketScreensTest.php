<?php

namespace Tests\Feature\Tickets;

use App\Models\Ticket;
use App\Models\TicketFile;
use App\Models\TicketReply;
use App\Models\User;
use App\Services\Tickets\TicketActivityPresenter;
use App\Services\Tickets\TicketStatistics;
use App\Services\Tickets\TicketWorkflowService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Storage;
use Tests\Feature\Tickets\Concerns\TicketFixtures;
use Tests\TestCase;

/**
 * Ecrans internes du module Tickets (lot 3) : liste, fiche, actions,
 * tableau de bord, parametres et onglet de la fiche client.
 *
 * Les regles metier sont deja couvertes par TicketAccessTest et
 * TicketWorkflowTest ; ces tests verifient le branchement HTTP : droits,
 * reponses JSON des actions et perimetre des donnees affichees.
 */
class TicketScreensTest extends TestCase
{

    use DatabaseTransactions;
    use TicketFixtures;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpTicketFixtures();

        // Aucun e-mail ni notification dans ces tests (lot 6)
        Event::fake([
            \App\Events\Tickets\TicketStatusChanged::class,
            \App\Events\Tickets\TicketAssigned::class,
            \App\Events\Tickets\TicketTransferred::class,
            \App\Events\Tickets\TicketRepliedToClient::class,
        ]);

        // Le module est actif pour l'equipe interne (migration du lot 3)
        DB::table('module_settings')->where('company_id', $this->company->id)
            ->where('module_name', 'tickets')->whereIn('type', ['admin', 'employee'])
            ->update(['status' => 'active']);
    }

    /**
     * Agit en tant que $user. user() et user_roles() sont memorises en
     * session : sans la vider, la requete suivante garderait l'identite de
     * l'utilisateur precedent (une vraie connexion regenere la session).
     */
    private function as(User $user): static
    {
        $this->flushSession();

        return $this->actingAs($user);
    }

    /** Lignes renvoyees par le tableau (requete AJAX de DataTables). */
    private function tableRows(User $user, array $params = []): array
    {
        $response = $this->as($user)
            ->withHeaders(['X-Requested-With' => 'XMLHttpRequest'])
            ->getJson(route('tickets.index', array_merge(['draw' => 1, 'start' => 0, 'length' => 50], $params)));

        // Les en-tetes poses par withHeaders persistent : on les retire pour
        // que les requetes suivantes du meme test ne soient pas vues comme ajax.
        $this->flushHeaders();

        $response->assertOk();

        return collect($response->json('data'))->pluck('id')
            ->map(fn ($rowId) => (int) str_replace('row-', '', $rowId))
            ->all();
    }

    public function test_la_liste_s_affiche_et_respecte_le_perimetre_du_departement(): void
    {
        $compta = $this->department('Comptabilite');
        $digital = $this->department('Digital');
        $moi = $this->employee($compta);

        $visible = $this->ticket($compta);
        $autre = $this->ticket($digital);
        $confieAMoi = $this->ticket($digital, ['agent_id' => $moi->id]);

        $this->as($moi)->get(route('tickets.index'))
            ->assertOk()
            ->assertSee(__('tickets.views.to_orient'));

        $lignes = $this->tableRows($moi);

        $this->assertContains($visible->id, $lignes);
        $this->assertContains($confieAMoi->id, $lignes);
        $this->assertNotContains($autre->id, $lignes);
    }

    public function test_la_direction_voit_tous_les_tickets_et_les_vues_filtrent(): void
    {
        $compta = $this->department('Comptabilite');
        $agent = $this->employee($compta);
        $dg = $this->director();

        $nonAttribue = $this->ticket($compta);
        $enCours = $this->ticket($compta, ['status' => 'in_progress', 'agent_id' => $agent->id]);
        $sansDepartement = $this->ticket(null);

        $tous = $this->tableRows($dg);
        $this->assertContains($nonAttribue->id, $tous);
        $this->assertContains($enCours->id, $tous);
        $this->assertContains($sansDepartement->id, $tous);

        $this->assertEqualsCanonicalizing([$enCours->id], array_intersect($this->tableRows($dg, ['view' => 'in_progress']), [$nonAttribue->id, $enCours->id, $sansDepartement->id]));
        $this->assertNotContains($enCours->id, $this->tableRows($dg, ['view' => 'unassigned']));
        $this->assertContains($sansDepartement->id, $this->tableRows($dg, ['view' => 'to_orient']));
        $this->assertNotContains($nonAttribue->id, $this->tableRows($dg, ['view' => 'to_orient']));

        // Filtre par departement et recherche par reference
        $this->assertNotContains($sansDepartement->id, $this->tableRows($dg, ['department' => $compta->id]));
        $this->assertSame([$enCours->id], $this->tableRows($dg, ['searchText' => $enCours->reference]));
    }

    public function test_la_liste_filtre_par_application_et_la_fiche_l_affiche(): void
    {
        $dg = $this->director();
        $taxflow = $this->ticket(null, ['application' => 'TaxFlow']);
        $autre = $this->ticket(null, ['application' => 'PaieFlow']);

        $this->assertSame([$taxflow->id], array_values(array_intersect(
            $this->tableRows($dg, ['application' => 'TaxFlow']),
            [$taxflow->id, $autre->id]
        )));
        $this->assertContains($taxflow->id, $this->tableRows($dg, ['searchText' => 'TaxFlow']));

        $this->as($dg)->get(route('tickets.index'))->assertOk()->assertSee('filter-application', false)->assertSee('PaieFlow');
        $this->as($dg)->get(route('tickets.show', $taxflow->ticket_number))->assertOk()->assertSee('TaxFlow');
    }

    public function test_la_fiche_est_refusee_hors_du_perimetre(): void
    {
        $compta = $this->department('Comptabilite');
        $digital = $this->department('Digital');
        $moi = $this->employee($compta);

        $this->as($moi)->get(route('tickets.show', $this->ticket($compta)->ticket_number))
            ->assertOk()
            ->assertSee(__('tickets.takeCharge'));

        $this->as($moi)->get(route('tickets.show', $this->ticket($digital)->ticket_number))
            ->assertForbidden();
    }

    public function test_prendre_en_charge_depuis_la_fiche(): void
    {
        $compta = $this->department('Comptabilite');
        $moi = $this->employee($compta);
        $ticket = $this->ticket($compta);

        $this->as($moi)->postJson(route('tickets.take', $ticket->id))
            ->assertOk()
            ->assertJson(['status' => 'success']);

        $ticket->refresh();
        $this->assertSame($moi->id, (int) $ticket->agent_id);
        $this->assertSame('in_progress', $ticket->status);
    }

    public function test_un_refus_metier_revient_en_message_d_erreur(): void
    {
        $compta = $this->department('Comptabilite');
        $digital = $this->department('Digital');
        $moi = $this->employee($compta);
        $horsDepartement = $this->employee($digital);
        $ticket = $this->ticket($compta, ['status' => 'resolved']);

        // Transition interdite : terminé -> à faire
        $this->as($moi)->postJson(route('tickets.status', $ticket->id), ['status' => 'todo'])
            ->assertOk()
            ->assertJson(['status' => 'fail', 'error_name' => 'invalid_transition']);

        // Collaborateur d'un autre departement
        $ouvert = $this->ticket($compta);
        $this->as($moi)->postJson(route('tickets.assign', $ouvert->id), ['agent_id' => $horsDepartement->id])
            ->assertOk()
            ->assertJson(['status' => 'fail', 'error_name' => 'agent_not_in_department']);

        $this->assertNull($ouvert->fresh()->agent_id);
    }

    public function test_un_statut_inconnu_est_rejete_par_la_validation(): void
    {
        $compta = $this->department('Comptabilite');
        $moi = $this->employee($compta);
        $ticket = $this->ticket($compta);

        $this->as($moi)->postJson(route('tickets.status', $ticket->id), ['status' => 'archived'])
            ->assertStatus(422);
    }

    public function test_changer_le_statut_avec_un_message_au_client_echappe_le_texte(): void
    {
        $compta = $this->department('Comptabilite');
        $moi = $this->employee($compta);
        $ticket = $this->ticket($compta);

        $this->as($moi)->postJson(route('tickets.status', $ticket->id), [
            'status' => 'pending',
            'message' => "Merci de nous transmettre <b>le bilan</b>\nCordialement",
            'notify_client' => 1,
        ])->assertJson(['status' => 'success']);

        $this->assertSame('pending', $ticket->fresh()->status);

        $reponse = TicketReply::where('ticket_id', $ticket->id)->where('type', 'reply')->latest('id')->first();
        $this->assertSame('Merci de nous transmettre &lt;b&gt;le bilan&lt;/b&gt;<br>' . "\n" . 'Cordialement', $reponse->message);
    }

    public function test_repondre_au_client_avec_une_piece_jointe_et_telecharger(): void
    {
        Storage::fake(config('filesystems.default'));

        $compta = $this->department('Comptabilite');
        $digital = $this->department('Digital');
        $moi = $this->employee($compta);
        $autre = $this->employee($digital);
        $ticket = $this->ticket($compta);

        $this->as($moi)->post(route('tickets.messages.store', $ticket->id), [
            'type' => 'reply',
            'message' => 'Voici le devis.',
            'files' => [UploadedFile::fake()->create('devis.pdf', 120, 'application/pdf')],
        ], ['X-Requested-With' => 'XMLHttpRequest', 'Accept' => 'application/json'])
            ->assertOk()
            ->assertJson(['status' => 'success']);

        $reponse = TicketReply::where('ticket_id', $ticket->id)->where('type', 'reply')->latest('id')->firstOrFail();
        $fichier = TicketFile::where('ticket_reply_id', $reponse->id)->firstOrFail();

        $this->assertTrue($fichier->visible_to_client);
        $this->assertSame('devis.pdf', $fichier->filename);

        $this->as($autre)->get(route('tickets.files.download', $fichier->id))->assertForbidden();
    }

    public function test_un_fichier_d_un_format_interdit_est_refuse(): void
    {
        $compta = $this->department('Comptabilite');
        $moi = $this->employee($compta);
        $ticket = $this->ticket($compta);

        $this->as($moi)->postJson(route('tickets.messages.store', $ticket->id), [
            'type' => 'note',
            'files' => [UploadedFile::fake()->create('script.exe', 10, 'application/octet-stream')],
        ])->assertStatus(422)->assertJsonValidationErrors('files.0');
    }

    public function test_sans_droit_de_reponse_seule_la_note_interne_est_possible(): void
    {
        $compta = $this->department('Comptabilite');
        $stagiaire = $this->employee($compta, ['reply_ticket_client' => 'none']);
        $ticket = $this->ticket($compta);

        $this->as($stagiaire)->get(route('tickets.show', $ticket->ticket_number))
            ->assertOk()
            ->assertDontSee(__('tickets.replyToClient'))
            ->assertSee(__('tickets.internalNote'));

        $this->as($stagiaire)->postJson(route('tickets.messages.store', $ticket->id), ['type' => 'reply', 'message' => 'Bonjour'])
            ->assertJson(['status' => 'fail', 'error_name' => 'forbidden']);

        $this->as($stagiaire)->postJson(route('tickets.messages.store', $ticket->id), ['type' => 'note', 'message' => 'A verifier'])
            ->assertJson(['status' => 'success']);

        $this->assertSame(1, TicketReply::where('ticket_id', $ticket->id)->where('type', 'note')->count());
        $this->assertSame(0, TicketReply::where('ticket_id', $ticket->id)->where('type', 'reply')->count());
    }

    public function test_la_fiche_affiche_les_messages_sans_executer_de_html(): void
    {
        $compta = $this->department('Comptabilite');
        $moi = $this->employee($compta);
        $ticket = $this->ticket($compta);

        $reply = new TicketReply();
        $reply->forceFill([
            'ticket_id' => $ticket->id,
            'user_id' => $ticket->user_id,
            'message' => '<p>Bonjour<img src=x onerror="alert(1)"></p><script>alert(2)</script>',
        ])->save();

        $this->as($moi)->get(route('tickets.show', $ticket->ticket_number))
            ->assertOk()
            ->assertSee('Bonjour')
            ->assertDontSee('onerror="alert(1)"', false)
            ->assertDontSee('<script>alert(2)</script>', false);
    }

    public function test_seuls_les_droits_complets_suppriment_un_ticket(): void
    {
        $compta = $this->department('Comptabilite');
        $moi = $this->employee($compta, ['delete_tickets' => 'added']);
        $ticket = $this->ticket($compta);

        $this->as($moi)->deleteJson(route('tickets.destroy', $ticket->id))->assertForbidden();
        $this->assertNotNull(Ticket::find($ticket->id));

        $this->as($this->admin)->deleteJson(route('tickets.destroy', $ticket->id))
            ->assertOk()
            ->assertJson(['action' => 'redirect']);
        $this->assertNull(Ticket::find($ticket->id));
    }

    public function test_les_indicateurs_du_tableau_de_bord(): void
    {
        $compta = $this->department('Comptabilite');
        $agent = $this->employee($compta);
        $dg = $this->director();

        $this->ticket($compta);                                                   // ouvert, non attribue
        $this->ticket($compta, ['status' => 'in_progress', 'agent_id' => $agent->id, 'due_date' => now()->subDays(2)->toDateString()]);
        $this->ticket(null, ['status' => 'pending']);                             // a orienter
        $termine = $this->ticket($compta, ['status' => 'resolved', 'agent_id' => $agent->id]);
        DB::table('tickets')->where('id', $termine->id)->update([
            'created_at' => now()->subHours(10),
            'resolved_at' => now()->subHours(4),
        ]);

        $stats = app(TicketStatistics::class)->compute($dg);

        $this->assertSame(4, $stats['total']);
        $this->assertSame(1, $stats['statuses']['open']);
        $this->assertSame(1, $stats['statuses']['in_progress']);
        $this->assertSame(1, $stats['statuses']['pending']);
        $this->assertSame(1, $stats['statuses']['resolved']);
        $this->assertSame(2, $stats['unassigned']);
        $this->assertSame(1, $stats['late']);
        $this->assertSame(1, $stats['to_orient']);
        $this->assertSame(6 * 3600, $stats['avg_treatment_seconds']);

        $parDepartement = collect($stats['by_department'])->pluck('count', 'label');
        $this->assertSame(3, $parDepartement['Comptabilite']);
        $this->assertSame(1, $parDepartement[__('tickets.noDepartment')]);

        // Un collaborateur ne compte que son perimetre
        $this->assertSame(3, app(TicketStatistics::class)->compute($agent)['total']);

        $this->as($dg)->get(route('tickets.dashboard'))->assertOk()->assertSee(__('tickets.stats.avgTreatment'));
    }

    public function test_les_parametres_d_orientation_sont_reserves_et_enregistres(): void
    {
        $digital = $this->department('Digital');
        $service = $this->service('abonnement', null);

        $this->as($this->employee($digital))->get(route('ticket-settings.index'))->assertForbidden();

        $this->grant($this->admin, ['manage_ticket_settings' => 'all']);

        $this->as($this->admin)->get(route('ticket-settings.index'))
            ->assertOk()
            ->assertSee($service->code);

        $this->as($this->admin)->putJson(route('ticket-settings.services'), [
            'services' => [
                $service->id => ['label' => 'Abonnement', 'department_id' => $digital->id, 'position' => 3, 'is_active' => 1],
            ],
        ])->assertOk()->assertJson(['status' => 'success']);

        $service->refresh();
        $this->assertSame('Abonnement', $service->label);
        $this->assertSame($digital->id, (int) $service->department_id);
        $this->assertSame(3, (int) $service->position);
    }

    public function test_l_onglet_tickets_de_la_fiche_client(): void
    {
        $compta = $this->department('Comptabilite');
        $client = $this->clientUser();
        $ticket = $this->ticket($compta, ['user_id' => $client->id, 'subject' => 'Adhesion au CGA']);
        $this->grant($this->admin, ['view_clients' => 'all']);

        $this->as($this->admin)->get(route('clients.show', $client->id) . '?tab=tickets')
            ->assertOk()
            ->assertSee('Adhesion au CGA')
            ->assertSee($ticket->reference);
    }

    public function test_l_ancien_onglet_tickets_du_tableau_de_bord_redirige_vers_le_module(): void
    {
        $this->as($this->admin)->get(route('dashboard.advanced') . '?tab=ticket')
            ->assertRedirect(route('tickets.dashboard'));
    }

    public function test_le_tableau_de_bord_general_et_le_menu_s_affichent_avec_le_module_actif(): void
    {
        $this->grant($this->admin, ['view_overview_dashboard' => 'all']);

        $this->as($this->admin)->get(route('dashboard.advanced') . '?tab=overview')
            ->assertOk()
            ->assertSee(route('tickets.index'), false);
    }

    public function test_l_historique_est_rendu_en_phrases(): void
    {
        $compta = $this->department('Comptabilite');
        $digital = $this->department('Digital');
        $moi = $this->employee($compta);
        $ticket = $this->ticket($compta);
        $workflow = app(TicketWorkflowService::class);

        $workflow->takeCharge($ticket, $moi);
        $workflow->transferDepartment($ticket->fresh(), $digital->id, $moi, 'Relève du digital');

        $lignes = app(TicketActivityPresenter::class)
            ->present($ticket->activities()->with('user')->reorder()->orderBy('id')->get())
            ->pluck('text')
            ->all();

        $this->assertContains(__('tickets.activity.assign', ['to' => $moi->name]), $lignes);
        $this->assertContains(__('tickets.activity.status', ['from' => 'Ouvert', 'to' => 'En cours']), $lignes);
        $this->assertContains(__('tickets.activity.department', ['from' => 'Comptabilite', 'to' => 'Digital']), $lignes);
    }

}
