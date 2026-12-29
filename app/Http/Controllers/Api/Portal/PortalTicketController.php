<?php

namespace App\Http\Controllers\Api\Portal;

use Illuminate\Routing\Controller;
use App\Http\Portal\PortalException;
use App\Http\Portal\PortalResponse;
use App\Http\Portal\PortalTicketPresenter;
use App\Http\Portal\PortalTicketValidator;
use App\Models\ApiClient;
use App\Services\Tickets\TicketIntakeService;
use Illuminate\Http\Request;

/**
 * Demandes du Portail Clients : POST /tickets et GET /tickets/{external_id}.
 *
 * La reception (client, orientation, reference, idempotence) est faite par
 * TicketIntakeService ; ce controleur traduit son resultat en reponse du
 * contrat : 201 cree, 200 deja recu, 409 conflit.
 */
class PortalTicketController extends Controller
{

    public function __construct(private readonly PortalTicketPresenter $presenter)
    {
    }

    public function store(Request $request, PortalTicketValidator $validator, TicketIntakeService $intake)
    {
        /** @var ApiClient $client */
        $client = $request->attributes->get('portal_client');
        $input = $request->json()->all();

        if (isset($input['external_id']) && is_string($input['external_id'])) {
            $request->attributes->set('portal_external_id', mb_substr($input['external_id'], 0, 100));
        }

        $donnees = $validator->validate($input);
        $resultat = $intake->receive($client, $donnees);
        $ticket = $resultat['ticket'];

        $request->attributes->set('portal_ticket_id', $ticket->id);

        if ($resultat['outcome'] === TicketIntakeService::CONFLICT) {
            throw new PortalException(
                PortalException::IDEMPOTENCY_CONFLICT,
                'Cet external_id a déjà été utilisé pour une autre demande.',
                409,
                ['external_id' => ['Déjà associé au ticket ' . $ticket->reference . ' avec un contenu différent.']]
            );
        }

        $cree = $resultat['outcome'] === TicketIntakeService::CREATED;

        return PortalResponse::success(
            $request,
            ['duplicate' => !$cree, 'data' => $this->presenter->present($ticket)],
            $cree ? 201 : 200,
            $cree ? ['Location' => route('portal.tickets.show', $ticket->external_reference)] : []
        );
    }

    public function show(Request $request, string $externalId, TicketIntakeService $intake)
    {
        /** @var ApiClient $client */
        $client = $request->attributes->get('portal_client');
        $request->attributes->set('portal_external_id', mb_substr($externalId, 0, 100));

        // Seules les demandes transmises avec la meme cle sont consultables
        $ticket = $intake->findExisting($client, $externalId);

        if (!$ticket) {
            throw PortalException::notFound();
        }

        $request->attributes->set('portal_ticket_id', $ticket->id);

        return PortalResponse::success($request, ['data' => $this->presenter->present($ticket)]);
    }

}
