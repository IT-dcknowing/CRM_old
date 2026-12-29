<?php

namespace App\Http\Requests\Tickets;

use App\Http\Requests\CoreRequest;

/**
 * Message ajoute depuis la fiche d'un ticket : reponse au client ou note
 * interne, avec pieces jointes facultatives.
 *
 * Les droits (traiter, ecrire au client) sont verifies par
 * TicketWorkflowService, seule source des regles metier.
 */
class TicketMessageRequest extends CoreRequest
{

    /** Memes formats que l'API du Portail Clients, plus les anciens formats Office. */
    const MIMES = 'pdf,jpg,jpeg,png,doc,docx,xls,xlsx';

    const MAX_FILES = 5;

    /** Ko par fichier. */
    const MAX_SIZE = 10240;

    public function authorize()
    {
        return true;
    }

    public function rules()
    {
        return [
            'type' => 'required|in:reply,note',
            'message' => 'nullable|string|max:20000|required_without:files',
            'files' => 'nullable|array|max:' . self::MAX_FILES,
            'files.*' => 'file|max:' . self::MAX_SIZE . '|mimes:' . self::MIMES,
        ];
    }

    public function attributes()
    {
        return [
            'message' => __('tickets.message'),
            'files' => __('tickets.attachments'),
            'files.*' => __('tickets.attachments'),
        ];
    }

}
