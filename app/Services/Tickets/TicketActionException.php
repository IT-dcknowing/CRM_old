<?php

namespace App\Services\Tickets;

use RuntimeException;

/**
 * Action refusee par une regle metier du module Tickets.
 *
 * Le code (une des constantes) permet a l'ecran comme a l'API de traduire le
 * refus sans analyser le message.
 */
class TicketActionException extends RuntimeException
{

    const FORBIDDEN = 'forbidden';
    const INVALID_TRANSITION = 'invalid_transition';
    const AGENT_NOT_IN_DEPARTMENT = 'agent_not_in_department';
    const AGENT_WITHOUT_DEPARTMENT = 'agent_without_department';
    const UNKNOWN_DEPARTMENT = 'unknown_department';
    const EMPTY_MESSAGE = 'empty_message';

    public function __construct(public readonly string $reason, string $message)
    {
        parent::__construct($message);
    }

    public static function forbidden(string $message = "Vous n'êtes pas autorisé à effectuer cette action sur ce ticket."): self
    {
        return new self(self::FORBIDDEN, $message);
    }

}
