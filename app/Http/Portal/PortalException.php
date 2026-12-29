<?php

namespace App\Http\Portal;

use RuntimeException;

/**
 * Erreur de l'API du Portail Clients, rendue au format du contrat :
 * { success: false, error: { code, message, details? }, request_id }.
 *
 * Les codes sont ceux de docs/api/portail-clients/openapi.yaml
 * (components.schemas.Error) : le portail s'appuie sur eux, ils sont stables.
 */
class PortalException extends RuntimeException
{

    const UNAUTHENTICATED = 'UNAUTHENTICATED';
    const FORBIDDEN = 'FORBIDDEN';
    const NOT_FOUND = 'NOT_FOUND';
    const IDEMPOTENCY_CONFLICT = 'IDEMPOTENCY_CONFLICT';
    const PAYLOAD_TOO_LARGE = 'PAYLOAD_TOO_LARGE';
    const UNSUPPORTED_MEDIA_TYPE = 'UNSUPPORTED_MEDIA_TYPE';
    const VALIDATION_ERROR = 'VALIDATION_ERROR';
    const RATE_LIMITED = 'RATE_LIMITED';
    const INTERNAL_ERROR = 'INTERNAL_ERROR';
    const SERVICE_UNAVAILABLE = 'SERVICE_UNAVAILABLE';

    /**
     * @param array<string, string[]>|null $details Erreurs par champ (notation pointee)
     * @param array<string, string|int> $headers En-tetes de reponse (Retry-After...)
     */
    public function __construct(
        public readonly string $errorCode,
        string $message,
        public readonly int $status,
        public readonly ?array $details = null,
        public readonly array $headers = [],
    ) {
        parent::__construct($message);
    }

    public static function unauthenticated(): self
    {
        return new self(self::UNAUTHENTICATED, 'Clé API absente ou invalide.', 401);
    }

    public static function forbidden(): self
    {
        return new self(self::FORBIDDEN, 'Accès refusé pour cette clé API.', 403);
    }

    public static function notFound(string $message = 'Aucune demande ne correspond à cet identifiant.'): self
    {
        return new self(self::NOT_FOUND, $message, 404);
    }

    public static function rateLimited(int $retryAfter): self
    {
        return new self(self::RATE_LIMITED, 'Trop de requêtes, réessayez plus tard.', 429, null, ['Retry-After' => max($retryAfter, 1)]);
    }

    public static function payloadTooLarge(string $message): self
    {
        return new self(self::PAYLOAD_TOO_LARGE, $message, 413);
    }

    public static function unsupportedMediaType(): self
    {
        return new self(self::UNSUPPORTED_MEDIA_TYPE, 'Le corps de la requête doit être en application/json.', 415);
    }

    /** @param array<string, string[]> $details */
    public static function validation(array $details, string $message = 'Les données transmises sont invalides.'): self
    {
        return new self(self::VALIDATION_ERROR, $message, 422, $details);
    }

}
