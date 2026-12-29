<?php

namespace App\Http\Controllers\Api\Portal;

use Illuminate\Routing\Controller;
use App\Http\Portal\PortalAttachmentInspector;
use App\Http\Portal\PortalResponse;
use App\Http\Portal\PortalTicketValidator;
use App\Models\ApiClient;
use App\Models\TicketService;
use App\Models\TicketType;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/**
 * Supervision et referentiels de l'API du Portail Clients :
 * GET /ping et GET /referentiels.
 */
class PortalController extends Controller
{

    const API_VERSION = '1.0';

    public function ping(Request $request)
    {
        /** @var ApiClient $client */
        $client = $request->attributes->get('portal_client');

        return PortalResponse::success($request, ['data' => [
            'api_version' => self::API_VERSION,
            'client' => Str::slug($client->name),
            'server_time' => now()->toIso8601String(),
        ]]);
    }

    public function referentiels(Request $request)
    {
        /** @var ApiClient $client */
        $client = $request->attributes->get('portal_client');

        $services = TicketService::withoutGlobalScopes()
            ->where('is_active', true)
            ->when($client->company_id, fn ($q) => $q->where('company_id', $client->company_id))
            ->orderBy('position')->orderBy('label')
            ->get(['code', 'label'])
            ->map(fn ($s) => ['code' => $s->code, 'label' => $s->label])
            ->values();

        $natures = TicketType::withoutGlobalScopes()
            ->whereNotNull('code')
            // Natures codifiees : celles de l'entreprise de la cle, ou globales (company_id vide)
            ->when($client->company_id, fn ($q) => $q->where(
                fn ($q) => $q->where('company_id', $client->company_id)->orWhereNull('company_id')
            ))
            ->orderBy('id')
            ->get(['code', 'type'])
            ->map(fn ($t) => ['code' => $t->code, 'label' => $t->type])
            ->values();

        return PortalResponse::success($request, ['data' => [
            'services' => $services,
            'request_types' => $natures,
            'limits' => [
                'max_attachments' => PortalTicketValidator::MAX_ATTACHMENTS,
                'max_file_size_bytes' => PortalTicketValidator::MAX_FILE_BYTES,
                'max_total_size_bytes' => PortalTicketValidator::MAX_TOTAL_BYTES,
                'allowed_mime_types' => PortalAttachmentInspector::ALLOWED,
            ],
        ]]);
    }

}
