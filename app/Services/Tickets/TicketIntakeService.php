<?php

namespace App\Services\Tickets;

use App\Enums\TicketPriority;
use App\Enums\TicketStatus;
use App\Events\Tickets\TicketReceived;
use App\Models\ApiClient;
use App\Models\Ticket;
use App\Models\TicketChannel;
use App\Models\TicketReply;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Reception d'une demande du Portail Clients (paragraphes 3 et 11 du cahier
 * des charges).
 *
 * Les donnees recues sont supposees deja validees (contrat d'API) ; les pieces
 * jointes arrivent decodees : [filename, mime_type, content].
 *
 * Idempotence (RG19) : la demande est identifiee par le couple
 * (api_client_id, external_reference), unique en base.
 * - deja recue avec le meme contenu -> le ticket existant est renvoye
 *   (duplicate), rien n'est cree ni envoye ;
 * - deja recue avec un contenu different -> conflit, rien n'est modifie ;
 * - deux envois simultanes : l'index unique refuse le second, qui est alors
 *   traite comme un renvoi.
 * Le contenu compare se limite a l'e-mail, l'objet et la description : un
 * renvoi dont seule la date de soumission a change n'est pas un conflit.
 *
 * Tout est enregistre dans une seule transaction ; l'evenement TicketReceived
 * (accuse de reception, notifications) n'est emis qu'apres sa validation.
 */
class TicketIntakeService
{

    const CREATED = 'created';
    const DUPLICATE = 'duplicate';
    const CONFLICT = 'conflict';

    private const CANAL = 'Portail Clients';

    public function __construct(
        private readonly ClientResolver $clients,
        private readonly TicketRoutingService $routing,
        private readonly TicketReferenceGenerator $references,
        private readonly TicketAttachmentStore $attachments,
        private readonly TicketActivityLogger $logger,
    ) {
    }

    /**
     * @param array $data Demande validee (voir docs/api/portail-clients/openapi.yaml).
     *                    attachments : liste de [filename, mime_type, content] decodes.
     * @return array{outcome: string, ticket: Ticket, warnings: string[]}
     */
    public function receive(ApiClient $apiClient, array $data): array
    {
        $hash = $this->payloadHash($data);

        $existing = $this->findExisting($apiClient, $data['external_id']);

        if ($existing) {
            return $this->replay($existing, $hash);
        }

        try {
            [$ticket, $warnings] = DB::transaction(fn () => $this->create($apiClient, $data, $hash));
        } catch (QueryException $e) {
            // Envoi simultane de la meme demande : l'index unique a refuse le second.
            $existing = $this->isUniqueViolation($e) ? $this->findExisting($apiClient, $data['external_id']) : null;

            if (!$existing) {
                throw $e;
            }

            return $this->replay($existing, $hash);
        }

        event(new TicketReceived($ticket, $warnings));

        return ['outcome' => self::CREATED, 'ticket' => $ticket, 'warnings' => $warnings];
    }

    /** Demande deja recue par ce client d'API, y compris si le ticket a ete supprime. */
    public function findExisting(ApiClient $apiClient, string $externalId): ?Ticket
    {
        return Ticket::withoutGlobalScopes()
            ->withTrashed()
            ->where('api_client_id', $apiClient->id)
            ->where('external_reference', $externalId)
            ->first();
    }

    /** Empreinte des champs compares lors d'un renvoi. */
    public function payloadHash(array $data): string
    {
        $normaliser = fn (?string $texte) => trim(str_replace(["\r\n", "\r"], "\n", (string) $texte));

        return hash('sha256', json_encode([
            Str::lower(trim($data['client']['email'])),
            $normaliser($data['subject']),
            $normaliser($data['description']),
        ]));
    }

    private function replay(Ticket $ticket, string $hash): array
    {
        $outcome = hash_equals((string) $ticket->external_payload_hash, $hash) ? self::DUPLICATE : self::CONFLICT;

        return ['outcome' => $outcome, 'ticket' => $ticket, 'warnings' => []];
    }

    /** @return array{0: Ticket, 1: string[]} */
    private function create(ApiClient $apiClient, array $data, string $hash): array
    {
        $companyId = (int) ($apiClient->company_id ?: DB::table('companies')->orderBy('id')->value('id'));

        $client = $this->clients->resolve($data['client'], $companyId);
        $requester = $client['user'];
        $warnings = $client['warnings'];

        $route = $this->routing->route($data['service'] ?? null);
        $type = $this->routing->findRequestType($data['request_type'] ?? null);

        if (!empty($data['service']) && !$route['service']) {
            $warnings[] = 'unknown_service';
        }

        $metadata = array_filter([
            'submitted_at' => $data['submitted_at'] ?? null,
            'service_saisi' => !empty($data['service']) && !$route['service'] ? $data['service'] : null,
            'nature_saisie' => !empty($data['request_type']) && !$type ? $data['request_type'] : null,
            'portail' => $data['metadata'] ?? null,
        ], fn ($v) => !is_null($v) && $v !== []);

        $numbers = $this->references->next();

        $ticket = new Ticket();
        $ticket->forceFill([
            'company_id' => $companyId,
            'ticket_number' => $numbers['ticket_number'],
            'reference' => $numbers['reference'],
            'user_id' => $requester->id,
            'subject' => trim($data['subject']),
            'status' => TicketStatus::Open->value,
            'priority' => TicketPriority::Medium->value,
            'channel_id' => $this->portalChannelId($companyId),
            'type_id' => $type?->id,
            'department_id' => $route['department_id'],
            'service_id' => $route['service']?->id,
            'application' => isset($data['application']) && trim((string) $data['application']) !== '' ? trim($data['application']) : null,
            'source' => Ticket::SOURCE_PORTAL,
            'api_client_id' => $apiClient->id,
            'external_reference' => $data['external_id'],
            'external_payload_hash' => $hash,
            'requester_name' => trim($data['client']['name']),
            'requester_email' => Str::lower(trim($data['client']['email'])),
            'requester_phone' => $data['client']['phone'] ?? null,
            'requester_company' => $data['client']['company'] ?? null,
            'mobile' => $data['client']['phone'] ?? null,
            'metadata' => $metadata ?: null,
            'added_by' => $requester->id,
            'last_updated_by' => $requester->id,
        ]);
        $ticket->save();

        // Demande initiale : premiere reponse du fil, ecrite par le client.
        // Le texte du portail est du texte brut : il est echappe ici, le fil
        // affichant du HTML.
        $reply = new TicketReply();
        $reply->ticket_id = $ticket->id;
        $reply->user_id = $requester->id;
        $reply->message = nl2br(e(trim($data['description'])), false);
        $reply->type = 'reply';
        $reply->save();

        foreach ($data['attachments'] ?? [] as $attachment) {
            $this->attachments->storeContent(
                $reply,
                $attachment['filename'],
                $attachment['content'],
                $attachment['mime_type'],
                $requester->id,
                true
            );
        }

        $this->logger->log($ticket, TicketActivityLogger::CREATE, null, array_filter([
            'source' => Ticket::SOURCE_PORTAL,
            'client_created' => $client['created'],
            'possible_duplicate_of' => $client['possible_duplicate_of'],
            'service' => $route['service']?->code,
            'warnings' => $warnings ?: null,
        ], fn ($v) => !is_null($v)));

        return [$ticket->fresh(), $warnings];
    }

    private function portalChannelId(int $companyId): ?int
    {
        $id = TicketChannel::withoutGlobalScopes()->where('channel_name', self::CANAL)->value('id');

        if ($id) {
            return (int) $id;
        }

        $channel = new TicketChannel();
        $channel->forceFill(['company_id' => $companyId, 'channel_name' => self::CANAL])->save();

        return $channel->id;
    }

    private function isUniqueViolation(QueryException $e): bool
    {
        return (int) ($e->errorInfo[1] ?? 0) === 1062;
    }

}
