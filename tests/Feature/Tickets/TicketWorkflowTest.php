<?php

namespace Tests\Feature\Tickets;

use App\Enums\TicketStatus;
use App\Events\Tickets\TicketAssigned;
use App\Events\Tickets\TicketRepliedToClient;
use App\Events\Tickets\TicketStatusChanged;
use App\Events\Tickets\TicketTransferred;
use App\Models\TicketActivity;
use App\Models\TicketFile;
use App\Services\Tickets\TicketActionException;
use App\Services\Tickets\TicketWorkflowService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Event;
use Tests\Feature\Tickets\Concerns\TicketFixtures;
use Tests\TestCase;

/**
 * Actions des collaborateurs : statuts, prise en charge, attribution,
 * transfert, notes internes et reponses au client.
 */
class TicketWorkflowTest extends TestCase
{

    use DatabaseTransactions;
    use TicketFixtures;

    private TicketWorkflowService $workflow;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpTicketFixtures();
        $this->workflow = app(TicketWorkflowService::class);
        Event::fake([TicketStatusChanged::class, TicketAssigned::class, TicketTransferred::class, TicketRepliedToClient::class]);
    }

    private function expectRefus(string $reason, callable $action): void
    {
        try {
            $action();
            $this->fail("Refus attendu : $reason");
        } catch (TicketActionException $e) {
            $this->assertSame($reason, $e->reason);
        }
    }

    public function test_changer_le_statut_trace_l_historique_et_emet_l_evenement(): void
    {
        $digital = $this->department('Transformation Digitale');
        $moi = $this->employee($digital);
        $ticket = $this->ticket($digital);

        $this->workflow->changeStatus($ticket, TicketStatus::InProgress, $moi);

        $ticket->refresh();
        $this->assertSame('in_progress', $ticket->status);
        $this->assertNotNull($ticket->taken_at);
        $this->assertSame($moi->id, (int) $ticket->last_updated_by);

        $activite = TicketActivity::where('ticket_id', $ticket->id)->where('type', 'status')->latest('id')->first();
        $this->assertSame($moi->id, (int) $activite->user_id);
        // assertEquals : MySQL réordonne les clés d'une colonne JSON, seul le contenu compte.
        $this->assertEquals(['by' => 'user', 'from' => 'open', 'to' => 'in_progress', 'reopened' => false, 'notify_client' => true], $activite->change_details);

        Event::assertDispatched(TicketStatusChanged::class, fn ($e) => $e->ticket->is($ticket)
            && $e->from === TicketStatus::Open && $e->to === TicketStatus::InProgress && $e->firstTakeover);
    }

    public function test_la_premiere_prise_en_charge_seule_est_signalee(): void
    {
        $digital = $this->department('Transformation Digitale');
        $moi = $this->employee($digital);
        $ticket = $this->ticket($digital);

        $this->workflow->changeStatus($ticket, TicketStatus::InProgress, $moi);
        $this->workflow->changeStatus($ticket, TicketStatus::Todo, $moi);
        $this->workflow->changeStatus($ticket, TicketStatus::InProgress, $moi);

        Event::assertDispatchedTimes(TicketStatusChanged::class, 3);
        Event::assertDispatched(TicketStatusChanged::class, fn ($e) => $e->to === TicketStatus::InProgress && !$e->firstTakeover);
    }

    public function test_une_transition_non_prevue_est_refusee(): void
    {
        $digital = $this->department('Transformation Digitale');
        $ticket = $this->ticket($digital, ['status' => 'closed']);

        $this->expectRefus(TicketActionException::INVALID_TRANSITION,
            fn () => $this->workflow->changeStatus($ticket, TicketStatus::Resolved, $this->admin));

        $this->assertSame('closed', $ticket->fresh()->status);
        Event::assertNotDispatched(TicketStatusChanged::class);
    }

    public function test_un_collaborateur_d_un_autre_departement_ne_peut_pas_agir(): void
    {
        $digital = $this->department('Transformation Digitale');
        $compta = $this->department('Assistance Comptable');
        $ticket = $this->ticket($digital);
        $comptable = $this->employee($compta);

        $this->expectRefus(TicketActionException::FORBIDDEN,
            fn () => $this->workflow->changeStatus($ticket, TicketStatus::InProgress, $comptable));
        $this->expectRefus(TicketActionException::FORBIDDEN, fn () => $this->workflow->takeCharge($ticket, $comptable));
    }

    public function test_terminer_puis_rouvrir_remet_les_dates_a_zero(): void
    {
        $digital = $this->department('Transformation Digitale');
        $moi = $this->employee($digital);
        $ticket = $this->ticket($digital, ['status' => 'in_progress']);

        $this->workflow->changeStatus($ticket, TicketStatus::Resolved, $moi);
        $this->assertNotNull($ticket->fresh()->resolved_at);

        $this->workflow->changeStatus($ticket, TicketStatus::Closed, $moi);
        $this->assertNotNull($ticket->fresh()->close_date);

        // Rouvrir un ticket ferme : reserve a qui voit tout.
        $this->expectRefus(TicketActionException::FORBIDDEN,
            fn () => $this->workflow->changeStatus($ticket, TicketStatus::InProgress, $moi));

        $this->workflow->changeStatus($ticket, TicketStatus::InProgress, $this->director());

        $ticket->refresh();
        $this->assertSame('in_progress', $ticket->status);
        $this->assertNull($ticket->resolved_at);
        $this->assertNull($ticket->close_date);
    }

    public function test_un_message_joint_au_statut_devient_une_reponse_au_client(): void
    {
        $digital = $this->department('Transformation Digitale');
        $moi = $this->employee($digital);
        $stagiaire = $this->employee($digital, ['reply_ticket_client' => 'none']);
        $ticket = $this->ticket($digital, ['status' => 'in_progress']);

        $this->expectRefus(TicketActionException::FORBIDDEN,
            fn () => $this->workflow->changeStatus($ticket, TicketStatus::Pending, $stagiaire, 'Merci de nous envoyer votre RCCM.'));

        $this->workflow->changeStatus($ticket, TicketStatus::Pending, $moi, 'Merci de nous envoyer votre RCCM.');

        $reponse = $ticket->reply()->latest('id')->first();
        $this->assertSame('reply', $reponse->type);
        $this->assertSame('Merci de nous envoyer votre RCCM.', $reponse->message);
        Event::assertDispatched(TicketStatusChanged::class, fn ($e) => $e->message?->is($reponse));
    }

    public function test_prendre_en_charge_attribue_le_ticket_et_le_passe_en_cours(): void
    {
        $digital = $this->department('Transformation Digitale');
        $moi = $this->employee($digital);
        $ticket = $this->ticket($digital);

        $this->workflow->takeCharge($ticket, $moi);

        $ticket->refresh();
        $this->assertSame($moi->id, (int) $ticket->agent_id);
        $this->assertSame('in_progress', $ticket->status);
        Event::assertDispatched(TicketAssigned::class, fn ($e) => $e->agent->is($moi));
        Event::assertDispatched(TicketStatusChanged::class, fn ($e) => $e->firstTakeover);
    }

    public function test_on_ne_peut_attribuer_qu_a_un_membre_du_departement(): void
    {
        $digital = $this->department('Transformation Digitale');
        $compta = $this->department('Assistance Comptable');
        $moi = $this->employee($digital);
        $collegue = $this->employee($digital);
        $comptable = $this->employee($compta);
        $ticket = $this->ticket($digital);

        $this->expectRefus(TicketActionException::AGENT_NOT_IN_DEPARTMENT,
            fn () => $this->workflow->assignAgent($ticket, $comptable, $moi));

        $this->workflow->assignAgent($ticket, $collegue, $moi);
        $this->assertSame($collegue->id, (int) $ticket->fresh()->agent_id);

        $activite = TicketActivity::where('ticket_id', $ticket->id)->where('type', 'assign')->latest('id')->first();
        $this->assertSame($collegue->id, $activite->change_details['to']);
    }

    public function test_attribuer_un_ticket_a_orienter_lui_donne_le_departement_du_collaborateur(): void
    {
        $compta = $this->department('Assistance Comptable');
        $comptable = $this->employee($compta);
        $ticket = $this->ticket(null);

        $this->workflow->assignAgent($ticket, $comptable, $this->admin);

        $ticket->refresh();
        $this->assertSame($compta->id, (int) $ticket->department_id);
        $this->assertSame($comptable->id, (int) $ticket->agent_id);
        Event::assertDispatched(TicketTransferred::class, fn ($e) => $e->toDepartmentId === $compta->id);

        $sansDepartement = $this->employee(null);
        $autre = $this->ticket(null);
        $this->expectRefus(TicketActionException::AGENT_WITHOUT_DEPARTMENT,
            fn () => $this->workflow->assignAgent($autre, $sansDepartement, $this->admin));
    }

    public function test_transferer_retire_le_collaborateur_qui_n_est_pas_du_nouveau_departement(): void
    {
        $digital = $this->department('Transformation Digitale');
        $compta = $this->department('Assistance Comptable');
        $moi = $this->employee($digital);
        $ticket = $this->ticket($digital, ['agent_id' => $moi->id]);

        $this->workflow->transferDepartment($ticket, $compta->id, $moi, 'Relève de la comptabilité');

        $ticket->refresh();
        $this->assertSame($compta->id, (int) $ticket->department_id);
        $this->assertNull($ticket->agent_id);

        $activite = TicketActivity::where('ticket_id', $ticket->id)->where('type', 'department')->latest('id')->first();
        $this->assertSame($digital->id, $activite->change_details['from']);
        $this->assertSame($compta->id, $activite->change_details['to']);
        $this->assertSame($moi->id, $activite->change_details['agent_removed']);
        $this->assertSame('Relève de la comptabilité', $activite->content);
        Event::assertDispatched(TicketTransferred::class);

        $this->expectRefus(TicketActionException::UNKNOWN_DEPARTMENT,
            fn () => $this->workflow->transferDepartment($ticket, 999999, $this->admin));
    }

    public function test_une_note_interne_n_est_pas_une_reponse_au_client(): void
    {
        $digital = $this->department('Transformation Digitale');
        $moi = $this->employee($digital);
        $ticket = $this->ticket($digital);

        $note = $this->workflow->addNote($ticket, $moi, 'Client connu, voir dossier 2025.');
        $this->assertSame('note', $note->type);
        Event::assertNotDispatched(TicketRepliedToClient::class);

        $reponse = $this->workflow->replyToClient($ticket, $moi, 'Votre devis est en préparation.');
        $this->assertSame('reply', $reponse->type);
        Event::assertDispatched(TicketRepliedToClient::class, fn ($e) => $e->reply->is($reponse));

        $this->expectRefus(TicketActionException::EMPTY_MESSAGE, fn () => $this->workflow->addNote($ticket, $moi, '<p> </p>'));
    }

    public function test_un_fichier_de_note_interne_ne_peut_pas_etre_rendu_visible_au_client(): void
    {
        $digital = $this->department('Transformation Digitale');
        $moi = $this->employee($digital);
        $ticket = $this->ticket($digital);
        $note = $this->workflow->addNote($ticket, $moi, 'Pièce interne');

        $fichier = new TicketFile();
        $fichier->forceFill(['user_id' => $moi->id, 'ticket_reply_id' => $note->id, 'filename' => 'interne.pdf', 'hashname' => 'x.pdf'])->save();

        $this->expectRefus(TicketActionException::FORBIDDEN, fn () => $this->workflow->setFileVisibility($fichier, true, $moi));
        $this->assertFalse((bool) $fichier->fresh()->visible_to_client);
    }

    public function test_changer_la_priorite_et_l_echeance(): void
    {
        $digital = $this->department('Transformation Digitale');
        $moi = $this->employee($digital);
        $ticket = $this->ticket($digital);

        $this->workflow->changePriority($ticket, 'urgent', $moi);
        $this->workflow->setDueDate($ticket, '2027-01-15', $moi);

        $ticket->refresh();
        $this->assertSame('urgent', $ticket->priority);
        $this->assertSame('2027-01-15', $ticket->due_date->toDateString());
        $this->assertEquals(['by' => 'user', 'from' => 'medium', 'to' => 'urgent'],
            TicketActivity::where('ticket_id', $ticket->id)->where('type', 'priority')->first()->change_details);
    }

}
