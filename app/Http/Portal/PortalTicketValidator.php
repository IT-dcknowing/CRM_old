<?php

namespace App\Http\Portal;

use Illuminate\Support\Facades\Validator;

/**
 * Validation d'une demande POST /tickets selon le contrat
 * (docs/api/portail-clients/openapi.yaml, CreateTicketRequest).
 *
 * - champs non prevus refuses (additionalProperties: false) ;
 * - pieces jointes decodees (base64 strict), taille et contenu reel verifies ;
 * - erreurs renvoyees par champ, en notation pointee.
 *
 * Renvoie les donnees attendues par TicketIntakeService : pieces jointes
 * sous la forme [filename, mime_type, content].
 */
class PortalTicketValidator
{

    const MAX_ATTACHMENTS = 5;
    const MAX_FILE_BYTES = 4 * 1024 * 1024;
    const MAX_TOTAL_BYTES = 10 * 1024 * 1024;

    private const CHAMPS = ['external_id', 'submitted_at', 'client', 'application', 'service', 'request_type', 'subject', 'description', 'attachments', 'metadata'];
    private const CHAMPS_CLIENT = ['name', 'email', 'phone', 'company', 'external_client_id'];
    private const CHAMPS_PIECE = ['filename', 'mime_type', 'content_base64'];

    public function __construct(private readonly PortalAttachmentInspector $inspector)
    {
    }

    /**
     * @throws PortalException 422 (donnees invalides) ou 413 (pieces jointes trop volumineuses)
     */
    public function validate(array $input): array
    {
        $erreurs = $this->unknownFields($input);

        $validator = Validator::make($input, [
            'external_id' => ['required', 'string', 'max:100', 'regex:/^[A-Za-z0-9_.:-]+$/'],
            'submitted_at' => ['required', 'string', 'regex:/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}(:\d{2}(\.\d{1,6})?)?(Z|[+-]\d{2}:?\d{2})$/', 'date'],
            'client' => ['required', 'array'],
            'client.name' => ['required', 'string', 'min:2', 'max:150'],
            'client.email' => ['required', 'string', 'email', 'max:191'],
            'client.phone' => ['nullable', 'string', 'max:30'],
            'client.company' => ['nullable', 'string', 'max:150'],
            'client.external_client_id' => ['nullable', 'string', 'max:100'],
            'application' => ['nullable', 'string', 'max:150'],
            'service' => ['nullable', 'string', 'max:100'],
            'request_type' => ['nullable', 'string', 'max:100'],
            'subject' => ['required', 'string', 'min:3', 'max:200'],
            'description' => ['required', 'string', 'min:1', 'max:10000'],
            'attachments' => ['nullable', 'array', 'max:' . self::MAX_ATTACHMENTS],
            'attachments.*' => ['array'],
            'attachments.*.filename' => ['required', 'string', 'max:150'],
            'attachments.*.mime_type' => ['required', 'string', 'in:' . implode(',', PortalAttachmentInspector::ALLOWED)],
            'attachments.*.content_base64' => ['required', 'string'],
            'metadata' => ['nullable', 'array', 'max:20'],
            'metadata.*' => ['nullable', 'string', 'max:500'],
        ], [
            'attachments.*.mime_type.in' => 'Type de fichier non autorisé.',
            'external_id.regex' => 'Caractères autorisés : lettres, chiffres, point, tiret, deux-points et tiret bas.',
            'submitted_at.regex' => 'Date ISO 8601 avec fuseau attendue (ex. 2026-12-29T10:15:00+00:00).',
        ]);

        if (isset($input['attachments']) && is_array($input['attachments']) && !array_is_list($input['attachments'])) {
            $erreurs['attachments'] = ['Liste de fichiers attendue.'];
        }

        foreach ($validator->errors()->toArray() as $champ => $messages) {
            $erreurs[$champ] = array_merge($erreurs[$champ] ?? [], $messages);
        }

        if ($erreurs) {
            throw PortalException::validation($erreurs);
        }

        $donnees = $validator->validated();
        $donnees['attachments'] = $this->decodeAttachments($input['attachments'] ?? []);

        // Les metadonnees sont des paires cle/valeur texte : une cle numerique (liste) est refusee
        if (!empty($donnees['metadata']) && array_is_list($donnees['metadata'])) {
            throw PortalException::validation(['metadata' => ['Objet clé/valeur attendu.']]);
        }

        return $donnees;
    }

    /** @return array<string, string[]> */
    private function unknownFields(array $input): array
    {
        $erreurs = [];
        $refuser = function (array $donnees, array $permis, string $prefixe) use (&$erreurs) {
            foreach (array_diff(array_keys($donnees), $permis) as $champ) {
                $erreurs[$prefixe . $champ] = ['Champ non autorisé.'];
            }
        };

        $refuser($input, self::CHAMPS, '');

        if (isset($input['client']) && is_array($input['client'])) {
            $refuser($input['client'], self::CHAMPS_CLIENT, 'client.');
        }

        if (isset($input['attachments']) && is_array($input['attachments'])) {
            foreach ($input['attachments'] as $i => $piece) {
                if (is_array($piece)) {
                    $refuser($piece, self::CHAMPS_PIECE, 'attachments.' . $i . '.');
                }
            }
        }

        return $erreurs;
    }

    /** @return array<int, array{filename: string, mime_type: string, content: string}> */
    private function decodeAttachments(array $pieces): array
    {
        $decodees = [];
        $erreurs = [];
        $total = 0;

        foreach ($pieces as $i => $piece) {
            $contenu = base64_decode(preg_replace('/\s+/', '', $piece['content_base64']), true);

            if ($contenu === false || $contenu === '') {
                $erreurs['attachments.' . $i . '.content_base64'] = ['Contenu base64 invalide.'];
                continue;
            }

            if (strlen($contenu) > self::MAX_FILE_BYTES) {
                throw PortalException::payloadTooLarge('Le fichier « ' . $piece['filename'] . ' » dépasse 4 Mo.');
            }

            $total += strlen($contenu);

            if (!$this->inspector->matches($contenu, $piece['mime_type'])) {
                $erreurs['attachments.' . $i . '.content_base64'] = ['Le contenu du fichier ne correspond pas au type déclaré.'];
                continue;
            }

            $decodees[] = ['filename' => $piece['filename'], 'mime_type' => $piece['mime_type'], 'content' => $contenu];
        }

        if ($total > self::MAX_TOTAL_BYTES) {
            throw PortalException::payloadTooLarge('Le volume total des pièces jointes dépasse 10 Mo.');
        }

        if ($erreurs) {
            throw PortalException::validation($erreurs);
        }

        return $decodees;
    }

}
