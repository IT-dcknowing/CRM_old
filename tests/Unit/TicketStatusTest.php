<?php

namespace Tests\Unit;

use App\Enums\TicketStatus;
use PHPUnit\Framework\TestCase;

/**
 * Cycle de vie d'un ticket (paragraphe 6 du cahier des charges).
 */
class TicketStatusTest extends TestCase
{

    public function test_les_six_statuts_du_cahier_des_charges_existent(): void
    {
        $this->assertSame(['open', 'todo', 'in_progress', 'pending', 'resolved', 'closed'], TicketStatus::values());
        $this->assertSame('Ouvert', TicketStatus::Open->label());
        $this->assertSame('En attente du client', TicketStatus::Pending->label());
    }

    public function test_un_ticket_ouvert_peut_etre_traite_ou_cloture_directement(): void
    {
        foreach ([TicketStatus::Todo, TicketStatus::InProgress, TicketStatus::Pending, TicketStatus::Resolved, TicketStatus::Closed] as $to) {
            $this->assertTrue(TicketStatus::Open->canTransitionTo($to), $to->value);
        }
    }

    public function test_un_ticket_ferme_ne_peut_que_etre_rouvert(): void
    {
        $this->assertSame([TicketStatus::InProgress], TicketStatus::Closed->allowedTransitions());
        $this->assertFalse(TicketStatus::Closed->canTransitionTo(TicketStatus::Resolved));
        $this->assertFalse(TicketStatus::Closed->canTransitionTo(TicketStatus::Open));
    }

    public function test_aucun_ticket_ne_revient_au_statut_ouvert(): void
    {
        foreach (TicketStatus::cases() as $from) {
            $this->assertFalse($from->canTransitionTo(TicketStatus::Open), $from->value);
        }
    }

    public function test_termine_et_ferme_sont_distincts_et_rouvrables(): void
    {
        $this->assertTrue(TicketStatus::Resolved->canTransitionTo(TicketStatus::Closed));
        $this->assertTrue(TicketStatus::Resolved->isReopeningTo(TicketStatus::InProgress));
        $this->assertTrue(TicketStatus::Closed->isReopeningTo(TicketStatus::InProgress));
        $this->assertFalse(TicketStatus::Resolved->isReopeningTo(TicketStatus::Closed));
        $this->assertFalse(TicketStatus::Open->isReopeningTo(TicketStatus::InProgress));
    }

    public function test_statuts_actifs(): void
    {
        $this->assertSame(['open', 'todo', 'in_progress', 'pending'], TicketStatus::activeValues());
    }

}
