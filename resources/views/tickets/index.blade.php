@extends('layouts.app')

@push('datatable-styles')
    @include('sections.datatable_css')
@endpush

@push('styles')
    <link rel="stylesheet" href="{{ asset('css/tickets.css') }}?v={{ @filemtime(public_path('css/tickets.css')) }}">
@endpush

@section('filter-section')

    <x-filters.filter-box>
        <!-- PERIODE -->
        <div class="select-box d-flex pr-2 border-right-grey border-right-grey-sm-0">
            <p class="mb-0 pr-2 f-14 text-dark-grey d-flex align-items-center">@lang('tickets.period')</p>
            <div class="select-status d-flex">
                <input type="text"
                    class="position-relative text-dark form-control border-0 p-2 text-left f-14 f-w-500 border-additional-grey"
                    id="datatableRange" placeholder="@lang('placeholders.dateRange')">
            </div>
        </div>

        <!-- DEPARTEMENT -->
        <div class="select-box d-flex py-2 px-lg-2 px-md-2 px-0 border-right-grey border-right-grey-sm-0">
            <p class="mb-0 pr-2 f-14 text-dark-grey d-flex align-items-center">@lang('tickets.department')</p>
            <div class="select-status">
                <select class="form-control select-picker tk-filter" id="filter-department" data-live-search="true" data-size="8">
                    <option value="all">@lang('tickets.all')</option>
                    <option value="none">@lang('tickets.noDepartment')</option>
                    @foreach ($departments as $department)
                        <option value="{{ $department->id }}">{{ $department->team_name }}</option>
                    @endforeach
                </select>
            </div>
        </div>

        <!-- STATUT -->
        <div class="select-box d-flex py-2 px-lg-2 px-md-2 px-0 border-right-grey border-right-grey-sm-0">
            <p class="mb-0 pr-2 f-14 text-dark-grey d-flex align-items-center">@lang('tickets.status')</p>
            <div class="select-status">
                <select class="form-control select-picker tk-filter" id="filter-status" data-size="8">
                    <option value="all">@lang('tickets.all')</option>
                    @foreach ($statuses as $status)
                        <option value="{{ $status->value }}">{{ $status->label() }}</option>
                    @endforeach
                </select>
            </div>
        </div>

        <!-- RECHERCHE -->
        <div class="task-search d-flex py-1 px-lg-3 px-0 border-right-grey align-items-center">
            <form class="w-100 mr-1 mr-lg-0 mr-md-1 ml-md-1 ml-0 ml-lg-0" onsubmit="return false;">
                <div class="input-group bg-grey rounded">
                    <div class="input-group-prepend">
                        <span class="input-group-text border-0 bg-additional-grey">
                            <i class="fa fa-search f-13 text-dark-grey"></i>
                        </span>
                    </div>
                    <input type="text" class="form-control f-14 p-1 border-additional-grey" id="search-text-field"
                        placeholder="@lang('tickets.search')">
                </div>
            </form>
        </div>

        <!-- REINITIALISER -->
        <div class="select-box d-flex py-1 px-lg-2 px-md-2 px-0">
            <x-forms.button-secondary class="btn-xs d-none" id="reset-filters" icon="times-circle">
                @lang('app.clearFilters')
            </x-forms.button-secondary>
        </div>

        <!-- FILTRES AVANCES -->
        <x-filters.more-filter-box>
            <div class="more-filter-items">
                <label class="f-14 text-dark-grey mb-12 text-capitalize" for="filter-priority">@lang('tickets.priority')</label>
                <div class="select-filter mb-4">
                    <div class="select-others">
                        <select class="form-control select-picker tk-filter" id="filter-priority" data-container="body">
                            <option value="all">@lang('tickets.all')</option>
                            @foreach ($priorities as $priority)
                                <option value="{{ $priority->value }}">{{ $priority->label() }}</option>
                            @endforeach
                        </select>
                    </div>
                </div>
            </div>

            @if ($applications->isNotEmpty())
                <div class="more-filter-items">
                    <label class="f-14 text-dark-grey mb-12 text-capitalize" for="filter-application">@lang('tickets.application')</label>
                    <div class="select-filter mb-4">
                        <div class="select-others">
                            <select class="form-control select-picker tk-filter" id="filter-application" data-live-search="true" data-container="body" data-size="8">
                                <option value="all">@lang('tickets.all')</option>
                                @foreach ($applications as $application)
                                    <option value="{{ $application }}">{{ $application }}</option>
                                @endforeach
                            </select>
                        </div>
                    </div>
                </div>
            @endif

            <div class="more-filter-items">
                <label class="f-14 text-dark-grey mb-12 text-capitalize" for="filter-service">@lang('tickets.service')</label>
                <div class="select-filter mb-4">
                    <div class="select-others">
                        <select class="form-control select-picker tk-filter" id="filter-service" data-live-search="true" data-container="body" data-size="8">
                            <option value="all">@lang('tickets.all')</option>
                            @foreach ($services as $service)
                                <option value="{{ $service->id }}">{{ $service->label }}</option>
                            @endforeach
                        </select>
                    </div>
                </div>
            </div>

            <div class="more-filter-items">
                <label class="f-14 text-dark-grey mb-12 text-capitalize" for="filter-client">@lang('tickets.client')</label>
                <div class="select-filter mb-4">
                    <div class="select-others">
                        <select class="form-control select-picker tk-filter" id="filter-client" data-live-search="true" data-container="body" data-size="8">
                            <option value="all">@lang('tickets.all')</option>
                            @foreach ($clients as $client)
                                <option value="{{ $client->id }}" data-subtext="{{ $client->email }}">{{ $client->name }}</option>
                            @endforeach
                        </select>
                    </div>
                </div>
            </div>
        </x-filters.more-filter-box>
    </x-filters.filter-box>

@endsection

@section('content')
    <div class="content-wrapper dck-front">

        <x-dck.page-head :titre="__('tickets.menu')"
                         :description="__('tickets.views.all') . ' : ' . $counts['all']">
            <x-slot name="actions">
                <x-forms.link-secondary :link="route('tickets.dashboard')" icon="chart-bar">
                    @lang('tickets.dashboard')
                </x-forms.link-secondary>
            </x-slot>
        </x-dck.page-head>

        {{-- Vues de la liste (cahier des charges, 4.2). Les compteurs sont
             calcules par TicketListQuery avec les memes regles que le tableau. --}}
        <nav class="tk-views" aria-label="@lang('tickets.menu')">
            @foreach (\App\Services\Tickets\TicketListQuery::VIEWS as $view)
                <a href="{{ route('tickets.index', ['view' => $view]) }}" data-view="{{ $view }}"
                   @class(['is-active' => $activeView === $view, 'is-alert' => $view === 'to_orient' && $counts['to_orient'] > 0])>
                    {{ __('tickets.views.' . $view) }} <b>{{ $counts[$view] }}</b>
                </a>
            @endforeach
        </nav>

        <div class="dck-card">
            <div class="dck-card__bar">
                <div id="table-actions" class="d-flex align-items-center"></div>
            </div>

            <div class="table-responsive">
                {!! $dataTable->table(['class' => 'table table-hover border-0 w-100']) !!}
            </div>
        </div>

    </div>
@endsection

@push('scripts')
    @include('sections.datatable_js')

    <script>
        let ticketView = @json($activeView);

        $('#tickets-table').on('preXhr.dt', function (e, settings, data) {
            const range = $('#datatableRange');
            const picker = range.data('daterangepicker');

            data['view'] = ticketView;
            data['startDate'] = range.val() ? picker.startDate.format('{{ company()->moment_date_format }}') : null;
            data['endDate'] = range.val() ? picker.endDate.format('{{ company()->moment_date_format }}') : null;
            data['department'] = $('#filter-department').val();
            data['status'] = $('#filter-status').val();
            data['priority'] = $('#filter-priority').val();
            data['service'] = $('#filter-service').val();
            data['application'] = $('#filter-application').val();
            data['client'] = $('#filter-client').val();
            data['searchText'] = $('#search-text-field').val();
        });

        const showTable = () => window.LaravelDataTables['tickets-table'].draw(false);

        const toggleReset = () => {
            const active = $('.tk-filter').toArray().some((el) => $(el).val() !== 'all')
                || $('#search-text-field').val() !== '' || $('#datatableRange').val() !== '';
            $('#reset-filters').toggleClass('d-none', !active);
        };

        $('.tk-filter').on('change', function () {
            toggleReset();
            showTable();
        });

        $('#datatableRange').on('apply.daterangepicker', function () {
            toggleReset();
            showTable();
        });

        let searchTimer = null;
        $('#search-text-field').on('keyup', function () {
            clearTimeout(searchTimer);
            searchTimer = setTimeout(function () {
                toggleReset();
                showTable();
            }, 300);
        });

        $('#reset-filters').click(function () {
            $('#filter-form')[0].reset();
            $('.filter-box .select-picker').selectpicker('refresh');
            toggleReset();
            showTable();
        });

        // Changement de vue sans recharger la page ; l'URL reste partageable
        $('.tk-views a').on('click', function (e) {
            e.preventDefault();
            ticketView = $(this).data('view');
            $('.tk-views a').removeClass('is-active');
            $(this).addClass('is-active');
            window.history.replaceState({}, '', this.href);
            showTable();
        });
    </script>
@endpush
