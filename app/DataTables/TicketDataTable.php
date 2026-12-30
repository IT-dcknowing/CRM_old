<?php

namespace App\DataTables;

use App\Enums\TicketStatus;
use App\Models\Ticket;
use App\Services\Tickets\TicketListQuery;
use Yajra\DataTables\Html\Button;
use Yajra\DataTables\Html\Column;

/**
 * Tableau general des tickets (cahier des charges, 4.3).
 *
 * Colonnes : reference, client, service, objet, departement, collaborateur,
 * priorite, statut, date de reception. La visibilite, les vues et les filtres
 * sont definis une seule fois dans TicketListQuery.
 */
class TicketDataTable extends BaseDataTable
{

    public function dataTable($query)
    {
        return datatables()->eloquent($query)
            ->editColumn('reference', function (Ticket $row) {
                return '<a href="' . route('tickets.show', $row->ticket_number) . '" class="dck-ref">'
                    . e($row->reference ?: '#' . $row->ticket_number) . '</a>';
            })
            ->editColumn('subject', function (Ticket $row) {
                $nature = $row->requestType?->type;

                return '<div class="dck-cell-stack">'
                    . '<a href="' . route('tickets.show', $row->ticket_number) . '" class="text-darkest-grey f-13 font-weight-semibold">'
                    . e(str($row->subject)->limit(60)) . '</a>'
                    . ($nature ? '<span class="f-12 text-dark-grey">' . e($nature) . '</span>' : '')
                    . '</div>';
            })
            ->addColumn('client', function (Ticket $row) {
                $nom = $row->requester?->name ?: $row->requester_name;
                $societe = $row->requester_company ?: $row->requester?->clientDetails?->company_name;

                $nomHtml = $row->requester
                    ? '<a href="' . route('clients.show', $row->user_id) . '" class="text-darkest-grey">' . e($nom) . '</a>'
                    : e($nom ?: '--');

                return '<div class="dck-cell-stack"><span class="f-13">' . $nomHtml . '</span>'
                    . ($societe ? '<span class="f-12 text-dark-grey">' . e($societe) . '</span>' : '')
                    . '</div>';
            })
            ->addColumn('service', function (Ticket $row) {
                $service = e($row->service?->label ?? '--');

                return $row->application
                    ? '<div class="dck-cell-stack"><span class="f-13">' . e($row->application) . '</span><span class="f-12 text-dark-grey">' . $service . '</span></div>'
                    : $service;
            })
            ->addColumn('department', function (Ticket $row) {
                return $row->department
                    ? e($row->department->team_name)
                    : '<span class="dck-badge is-warn">' . e(__('tickets.noDepartment')) . '</span>';
            })
            ->addColumn('agent', function (Ticket $row) {
                if (!$row->agent) {
                    return '<span class="text-lightest f-13">' . e(__('tickets.notAssigned')) . '</span>';
                }

                return '<div class="media align-items-center">'
                    . '<img src="' . $row->agent->image_url . '" class="mr-2 taskEmployeeImg rounded-circle" alt="">'
                    . '<span class="f-13">' . e($row->agent->name) . '</span></div>';
            })
            ->editColumn('priority', fn (Ticket $row) => view('components.tickets.priority', ['priority' => $row->priority])->render())
            ->editColumn('status', function (Ticket $row) {
                $badge = view('components.tickets.status', ['status' => $row->status])->render();

                if ($row->due_date && $row->due_date->lt(now()->startOfDay()) && TicketStatus::tryFrom($row->status)?->isActive()) {
                    $badge .= ' <span class="dck-badge is-err">' . e(__('tickets.late')) . '</span>';
                }

                return '<div class="dck-cell-stack">' . $badge . '</div>';
            })
            ->editColumn('created_at', function (Ticket $row) {
                return '<span class="dck-date">'
                    . $row->created_at?->timezone($this->company->timezone)->translatedFormat($this->company->date_format . ' H:i')
                    . '</span>';
            })
            ->addColumn('action', function (Ticket $row) {
                return '<a href="' . route('tickets.show', $row->ticket_number) . '" class="btn btn-sm btn-secondary f-12">'
                    . e(__('app.view')) . '</a>';
            })
            ->smart(false)
            ->setRowId(fn ($row) => 'row-' . $row->id)
            ->rawColumns(['reference', 'subject', 'client', 'service', 'department', 'agent', 'priority', 'status', 'created_at', 'action']);
    }

    public function query(Ticket $model)
    {
        $lists = app(TicketListQuery::class);
        $request = $this->request();

        $query = $lists->visible(user())
            ->with([
                'requester:id,name,image,email',
                'requester.clientDetails:id,user_id,company_name',
                'agent:id,name,image',
                'department:id,team_name',
                'service:id,label',
                'requestType:id,type',
            ])
            ->select('tickets.*');

        $lists->applyView($query, $request->get('view'), user());

        return $lists->applyFilters($query, [
            'department' => $request->get('department'),
            'status' => $request->get('status'),
            'priority' => $request->get('priority'),
            'service' => $request->get('service'),
            'application' => $request->get('application'),
            'client' => $request->get('client'),
            'start' => $request->get('startDate'),
            'end' => $request->get('endDate'),
            'search' => $request->get('searchText'),
        ]);
    }

    public function html()
    {
        // Tri par defaut : date de reception, la plus recente en tete
        $dataTable = $this->setBuilder('tickets-table', 8)
            ->parameters([
                'initComplete' => 'function () {
                    window.LaravelDataTables["tickets-table"].buttons().container().appendTo("#table-actions")
                }',
            ]);

        if (canDataTableExport()) {
            $dataTable->buttons(Button::make(['extend' => 'excel', 'text' => '<i class="fa fa-file-export"></i> ' . trans('app.exportExcel')]));
        }

        return $dataTable;
    }

    protected function getColumns()
    {
        return [
            __('tickets.reference') => ['data' => 'reference', 'name' => 'tickets.reference', 'title' => __('tickets.reference')],
            __('tickets.client') => ['data' => 'client', 'name' => 'tickets.requester_name', 'title' => __('tickets.client'), 'orderable' => false],
            __('tickets.service') => ['data' => 'service', 'name' => 'tickets.service_id', 'title' => __('tickets.service'), 'orderable' => false],
            __('tickets.subject') => ['data' => 'subject', 'name' => 'tickets.subject', 'title' => __('tickets.subject')],
            __('tickets.department') => ['data' => 'department', 'name' => 'tickets.department_id', 'title' => __('tickets.department'), 'orderable' => false],
            __('tickets.agent') => ['data' => 'agent', 'name' => 'tickets.agent_id', 'title' => __('tickets.agent'), 'orderable' => false],
            __('tickets.priority') => ['data' => 'priority', 'name' => 'tickets.priority', 'title' => __('tickets.priority')],
            __('tickets.status') => ['data' => 'status', 'name' => 'tickets.status', 'title' => __('tickets.status')],
            __('tickets.receivedAt') => ['data' => 'created_at', 'name' => 'tickets.created_at', 'title' => __('tickets.receivedAt')],
            Column::computed('action', '')
                ->exportable(false)
                ->printable(false)
                ->orderable(false)
                ->searchable(false)
                ->addClass('text-right pr-20'),
        ];
    }

}
