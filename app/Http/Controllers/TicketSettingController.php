<?php

namespace App\Http\Controllers;

use App\Helper\Reply;
use App\Models\ApiClient;
use App\Models\Team;
use App\Models\TicketService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Parametres du module Tickets.
 *
 * - Orientation automatique : chaque service du Portail Clients est confie a
 *   un departement (cahier des charges, 5.1). Les codes de service font
 *   partie du contrat d'API : seuls libelle, departement, ordre et activation
 *   se modifient ici.
 * - Acces API : consultation des cles. Leur creation et leur revocation se
 *   font en ligne de commande, pour qu'une cle ne transite jamais par l'ecran.
 *
 * Reserve a la permission manage_ticket_settings (admin par defaut).
 */
class TicketSettingController extends AccountBaseController
{

    public function __construct()
    {
        parent::__construct();
        $this->pageTitle = 'tickets.settings';
        $this->activeSettingMenu = 'ticket_settings';

        $this->middleware(function ($request, $next) {
            abort_403(!(user()->permission('manage_ticket_settings') === 'all' && in_array('tickets', user_modules())));

            return $next($request);
        });
    }

    public function index()
    {
        $this->services = TicketService::orderBy('position')->orderBy('label')->get();
        $this->departments = Team::orderBy('team_name')->get(['id', 'team_name']);
        $this->apiClients = ApiClient::orderBy('name')->get();

        return view('ticket-settings.index', $this->data);
    }

    public function updateServices(Request $request)
    {
        $data = $request->validate([
            'services' => 'required|array',
            'services.*.label' => 'required|string|max:150',
            'services.*.department_id' => 'nullable|integer|exists:teams,id',
            'services.*.position' => 'nullable|integer|min:0|max:1000',
            'services.*.is_active' => 'nullable|boolean',
        ], [], [
            'services.*.label' => __('tickets.settingsPage.label'),
            'services.*.department_id' => __('tickets.department'),
            'services.*.position' => __('tickets.settingsPage.position'),
        ]);

        DB::transaction(function () use ($data) {
            $services = TicketService::whereIn('id', array_keys($data['services']))->get()->keyBy('id');

            foreach ($data['services'] as $id => $values) {
                $service = $services->get((int) $id);

                if (!$service) {
                    continue;
                }

                $service->label = trim($values['label']);
                $service->department_id = !empty($values['department_id']) ? (int) $values['department_id'] : null;
                $service->position = (int) ($values['position'] ?? $service->position);
                $service->is_active = (bool) ($values['is_active'] ?? false);
                $service->save();
            }
        });

        return Reply::success(__('tickets.messages.settingsSaved'));
    }

}
