<?php

namespace App\Enums;

/**
 * Priorites d'un ticket (paragraphe 6.1). Les valeurs sont celles de la
 * colonne tickets.priority de Worksuite.
 */
enum TicketPriority: string
{

    // phpcs:disable
    case Low = 'low';
    case Medium = 'medium';
    case High = 'high';
    case Urgent = 'urgent';
    // phpcs:enable

    public function label(): string
    {
        return match ($this) {
            self::Low => 'Basse',
            self::Medium => 'Normale',
            self::High => 'Élevée',
            self::Urgent => 'Urgente',
        };
    }

    /** @return string[] */
    /** Ton du badge dans le front « dck » ; null = neutre. */
    public function tone(): ?string
    {
        return match ($this) {
            self::Low => 'wait',
            self::Medium => null,
            self::High => 'warn',
            self::Urgent => 'err',
        };
    }

    public static function values(): array
    {
        return array_map(fn (self $priority) => $priority->value, self::cases());
    }

}
