<?php

namespace Tests\Feature\Tickets;

use App\Models\Ticket;
use App\Services\Tickets\TicketAccess;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\Feature\Tickets\Concerns\TicketFixtures;
use Tests\TestCase;

/**
 * Regles d'acces : appartenance au departement, sans role de responsable
 * (decision du 29/12/2026), permissions existantes de TaskFlow.
 */
class TicketAccessTest extends TestCase
{

    use DatabaseTransactions;
    use TicketFixtures;

    private TicketAccess $access;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpTicketFixtures();
        $this->access = app(TicketAccess::class);
    }

    private function visibleIds($user): array
    {
        return Ticket::withoutGlobalScopes()->visibleTo($user)->pluck('id')->sort()->values()->all();
    }

    public function test_un_collaborateur_voit_les_tickets_de_son_departement_et_ceux_qui_lui_sont_attribues(): void
    {
        $digital = $this->department('Transformation Digitale');
        $compta = $this->department('Assistance Comptable');
        $moi = $this->employee($digital);

        $duDepartement = $this->ticket($digital);
        $attribueAilleurs = $this->ticket($compta, ['agent_id' => $moi->id]);
        $autreDepartement = $this->ticket($compta);
        $aOrienter = $this->ticket(null);

        $this->assertSame(collect([$duDepartement->id, $attribueAilleurs->id])->sort()->values()->all(), $this->visibleIds($moi));
        $this->assertTrue($this->access->canView($moi, $duDepartement));
        $this->assertTrue($this->access->canView($moi, $attribueAilleurs));
        $this->assertFalse($this->access->canView($moi, $autreDepartement));
        $this->assertFalse($this->access->canView($moi, $aOrienter));
    }

    public function test_l_administrateur_et_la_direction_voient_tous_les_tickets(): void
    {
        $digital = $this->department('Transformation Digitale');
        $tickets = collect([$this->ticket($digital), $this->ticket(null)])->pluck('id')->sort()->values()->all();
        $dg = $this->director();

        $this->assertSame($tickets, array_values(array_intersect($this->visibleIds($this->admin), $tickets)));
        $this->assertSame($tickets, array_values(array_intersect($this->visibleIds($dg), $tickets)));
        $this->assertTrue($this->access->seesAll($dg));
    }

    public function test_view_tickets_none_ne_donne_acces_a_rien(): void
    {
        $digital = $this->department('Transformation Digitale');
        $bloque = $this->employee($digital, ['view_tickets' => 'none']);
        $ticket = $this->ticket($digital, ['agent_id' => $bloque->id]);

        $this->assertSame([], $this->visibleIds($bloque));
        $this->assertFalse($this->access->canView($bloque, $ticket));
    }

    public function test_un_collaborateur_sans_departement_ne_voit_que_ses_tickets(): void
    {
        $digital = $this->department('Transformation Digitale');
        $sansDepartement = $this->employee(null);
        $attribue = $this->ticket($digital, ['agent_id' => $sansDepartement->id]);
        $this->ticket($digital);
        $this->ticket(null);

        $this->assertSame([$attribue->id], $this->visibleIds($sansDepartement));
    }

    public function test_traiter_demande_edit_tickets_et_repondre_demande_reply_ticket_client(): void
    {
        $digital = $this->department('Transformation Digitale');
        $ticket = $this->ticket($digital);
        $lecteur = $this->employee($digital, ['edit_tickets' => 'none']);
        $stagiaire = $this->employee($digital, ['reply_ticket_client' => 'none']);
        $collaborateur = $this->employee($digital);

        $this->assertTrue($this->access->canView($lecteur, $ticket));
        $this->assertFalse($this->access->canTreat($lecteur, $ticket));

        $this->assertTrue($this->access->canTreat($stagiaire, $ticket));
        $this->assertFalse($this->access->canReplyToClient($stagiaire, $ticket));

        $this->assertTrue($this->access->canReplyToClient($collaborateur, $ticket));
        $this->assertTrue($this->access->canReplyToClient($this->admin, $ticket));
    }

    public function test_un_ticket_ferme_ne_se_rouvre_que_par_qui_voit_tout(): void
    {
        $digital = $this->department('Transformation Digitale');
        $collaborateur = $this->employee($digital);
        $termine = $this->ticket($digital, ['status' => 'resolved']);
        $ferme = $this->ticket($digital, ['status' => 'closed']);

        $this->assertTrue($this->access->canReopen($collaborateur, $termine));
        $this->assertFalse($this->access->canReopen($collaborateur, $ferme));
        $this->assertTrue($this->access->canReopen($this->director(), $ferme));
    }

    public function test_a_orienter_inclut_les_departements_sans_collaborateur_actif(): void
    {
        $avecEquipe = $this->department('Transformation Digitale');
        $vide = $this->department('Levée de Fonds');
        $this->employee($avecEquipe);

        $sansDepartement = $this->ticket(null);
        $departementVide = $this->ticket($vide);
        $oriente = $this->ticket($avecEquipe);

        $ids = Ticket::withoutGlobalScopes()->toOrient()->pluck('id')->all();

        $this->assertContains($sansDepartement->id, $ids);
        $this->assertContains($departementVide->id, $ids);
        $this->assertNotContains($oriente->id, $ids);
    }

}
