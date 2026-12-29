<?php

namespace App\Http\Controllers;

use App\Enums\TicketStatus;
use App\Models\Team;
use App\Models\TicketService;
use App\Services\Tickets\TicketAccess;
use App\Services\Tickets\TicketStatistics;

/**
 * Tableau de bord du module Tickets (cahier des charges, 12).
 *
 * Chacun voit les indicateurs de son perimetre : la Direction et l'admin
 * tout le cabinet, un collaborateur son departement et ses tickets.
 */
class TicketDashboardController extends AccountBaseController
{

    public function __construct()
    {
        parent::__construct();
        $this->pageTitle = 'tickets.dashboard';

        $this->middleware(function ($request, $next) {
            abort_403(!in_array('tickets', $this->user->modules) || in_array('client', user_roles()));

            return $next($request);
        });
    }

    public function index(TicketStatistics $statistics, TicketAccess $access)
    {
        abort_403(!$access->isAdmin(user()) && user()->permission('view_tickets') === 'none');

        $this->filters = [
            'start' => request('start'),
            'end' => request('end'),
            'department' => request('department'),
            'service' => request('service'),
            'status' => request('status'),
        ];

        $this->stats = $statistics->compute(user(), $this->filters);
        $this->departments = Team::orderBy('team_name')->get(['id', 'team_name']);
        $this->services = TicketService::orderBy('position')->orderBy('label')->get(['id', 'label']);
        $this->statuses = TicketStatus::cases();

        return view('tickets.dashboard', $this->data);
    }

}
