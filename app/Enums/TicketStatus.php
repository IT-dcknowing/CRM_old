<?php

namespace App\Enums;

/**
 * Statuts d'un ticket (paragraphe 6 du cahier des charges).
 *
 * Les quatre valeurs historiques de Worksuite (open, pending, resolved,
 * closed) gardent leur sens ; todo et in_progress s'y ajoutent.
 *
 * Termine (resolved) et Ferme (closed) sont distincts (RG17) : un ticket
 * termine a un resultat communicable au client, un ticket ferme est un dossier
 * definitivement clos. Rouvrir un ticket ferme demande des droits etendus
 * (voir TicketAccess::canReopen).
 */
enum TicketStatus: string
{

    // phpcs:disable
    case Open = 'open';
    case Todo = 'todo';
    case InProgress = 'in_progress';
    case Pending = 'pending';
    case Resolved = 'resolved';
    case Closed = 'closed';
    // phpcs:enable

    public function label(): string
    {
        return match ($this) {
            self::Open => 'Ouvert',
            self::Todo => 'À faire',
            self::InProgress => 'En cours',
            self::Pending => 'En attente du client',
            self::Resolved => 'Terminé',
            self::Closed => 'Fermé',
        };
    }

    /** Couleur de pastille, dans la palette deja utilisee par l'application. */
    /**
     * Libelle montre au client dans son espace de suivi : formule de son
     * point de vue, sans le vocabulaire interne (« À faire », « Ouvert »).
     */
    public function clientLabel(): string
    {
        return match ($this) {
            self::Open => 'Reçue',
            self::Todo => 'Prise en compte',
            self::InProgress => 'En cours de traitement',
            self::Pending => 'En attente de votre retour',
            self::Resolved => 'Traitée',
            self::Closed => 'Clôturée',
        };
    }

    /** Ton du badge dans l'espace client (une demande recue n'est pas une alerte). */
    public function clientTone(): string
    {
        return match ($this) {
            self::Open, self::Todo => 'wait',
            self::InProgress => 'info',
            self::Pending => 'warn',
            self::Resolved => 'ok',
            self::Closed => 'closed',
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::Open => '#d21010',
            self::Todo => '#f5c308',
            self::InProgress => '#1d82f5',
            self::Pending => '#fd7e14',
            self::Resolved => '#00b5ff',
            self::Closed => '#2cb100',
        };
    }

    /** Ton du badge dans le front « dck » (classes .dck-badge.is-*). */
    public function tone(): string
    {
        return match ($this) {
            self::Open => 'err',
            self::Todo => 'wait',
            self::InProgress => 'info',
            self::Pending => 'warn',
            self::Resolved => 'ok',
            self::Closed => 'closed',
        };
    }

    /** Statuts accessibles depuis celui-ci. */
    public function allowedTransitions(): array
    {
        return match ($this) {
            self::Open => [self::Todo, self::InProgress, self::Pending, self::Resolved, self::Closed],
            self::Todo => [self::InProgress, self::Pending, self::Resolved, self::Closed],
            self::InProgress => [self::Todo, self::Pending, self::Resolved, self::Closed],
            self::Pending => [self::InProgress, self::Resolved, self::Closed],
            self::Resolved => [self::InProgress, self::Closed],
            self::Closed => [self::InProgress],
        };
    }

    public function canTransitionTo(self $to): bool
    {
        return in_array($to, $this->allowedTransitions(), true);
    }

    /** Le ticket est encore a traiter (ni termine, ni ferme). */
    public function isActive(): bool
    {
        return !in_array($this, [self::Resolved, self::Closed], true);
    }

    /** Passer de $this a $to revient a rouvrir le ticket. */
    public function isReopeningTo(self $to): bool
    {
        return !$this->isActive() && $to->isActive();
    }

    /** @return string[] */
    public static function values(): array
    {
        return array_map(fn (self $status) => $status->value, self::cases());
    }

    /** @return string[] Statuts « actifs » (pour les requetes). */
    public static function activeValues(): array
    {
        return array_map(
            fn (self $status) => $status->value,
            array_filter(self::cases(), fn (self $status) => $status->isActive())
        );
    }

}
