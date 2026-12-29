@extends('layouts.app')

@push('styles')
    <link rel="stylesheet" href="{{ asset('css/tickets.css') }}?v={{ @filemtime(public_path('css/tickets.css')) }}">
@endpush

@section('filter-section')
    <x-dck.back :href="route('tickets.index')" :libelle="__('tickets.back')" />
@endsection

@php
    $s = $stats['statuses'];
@endphp

@section('content')
    <div class="content-wrapper dck-front">

        <x-dck.page-head :titre="__('tickets.dashboard')" />

        {{-- Filtres : periode de reception, departement, service, statut --}}
        <form method="GET" action="{{ route('tickets.dashboard') }}" class="dck-card mb-3">
            <div class="tk-section d-flex flex-wrap align-items-end" style="gap:12px">
                <div>
                    <label class="f-13 text-dark-grey mb-1" for="start">@lang('tickets.period')</label>
                    <div class="d-flex align-items-center" style="gap:6px">
                        <input type="date" name="start" id="start" class="form-control f-13" value="{{ $filters['start'] }}">
                        <span class="text-dark-grey">→</span>
                        <input type="date" name="end" class="form-control f-13" value="{{ $filters['end'] }}" aria-label="@lang('tickets.period')">
                    </div>
                </div>
                <div>
                    <label class="f-13 text-dark-grey mb-1" for="department">@lang('tickets.department')</label>
                    <select name="department" id="department" class="form-control select-picker" data-live-search="true" data-size="8">
                        <option value="all">@lang('tickets.all')</option>
                        <option value="none" @selected($filters['department'] === 'none')>@lang('tickets.noDepartment')</option>
                        @foreach ($departments as $department)
                            <option value="{{ $department->id }}" @selected((string) $filters['department'] === (string) $department->id)>{{ $department->team_name }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="f-13 text-dark-grey mb-1" for="service">@lang('tickets.service')</label>
                    <select name="service" id="service" class="form-control select-picker" data-live-search="true" data-size="8">
                        <option value="all">@lang('tickets.all')</option>
                        @foreach ($services as $service)
                            <option value="{{ $service->id }}" @selected((string) $filters['service'] === (string) $service->id)>{{ $service->label }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="f-13 text-dark-grey mb-1" for="status">@lang('tickets.status')</label>
                    <select name="status" id="status" class="form-control select-picker">
                        <option value="all">@lang('tickets.all')</option>
                        @foreach ($statuses as $status)
                            <option value="{{ $status->value }}" @selected($filters['status'] === $status->value)>{{ $status->label() }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="d-flex" style="gap:8px">
                    <button type="submit" class="btn btn-primary">@lang('tickets.applyFilters')</button>
                    <a href="{{ route('tickets.dashboard') }}" class="btn btn-secondary">@lang('app.clearFilters')</a>
                </div>
            </div>
        </form>

        {{-- Indicateurs principaux --}}
        <div class="dck-grid dck-grid--4 mb-3">
            <x-dck.kpi icone="bi-inbox" :libelle="__('tickets.stats.total')" :valeur="$stats['total']" />
            <x-dck.kpi icone="bi-person-dash" ton="warn" :libelle="__('tickets.stats.unassigned')" :valeur="$stats['unassigned']" />
            <x-dck.kpi icone="bi-alarm" ton="err" :libelle="__('tickets.stats.late')" :valeur="$stats['late']" />
            <x-dck.kpi icone="bi-stopwatch" ton="info" :libelle="__('tickets.stats.avgTreatment')"
                       :valeur="\App\Services\Tickets\TicketStatistics::formatDuration($stats['avg_treatment_seconds'])"
                       :sous="__('tickets.stats.avgTreatmentHint')" />
        </div>

        {{-- Repartition par statut --}}
        <div class="dck-grid dck-grid--4 mb-3">
            <x-dck.kpi icone="bi-envelope-open" ton="err" :libelle="__('tickets.stats.open')" :valeur="$s['open']" />
            <x-dck.kpi icone="bi-list-check" :libelle="__('tickets.stats.todo')" :valeur="$s['todo']" />
            <x-dck.kpi icone="bi-arrow-repeat" ton="info" :libelle="__('tickets.stats.in_progress')" :valeur="$s['in_progress']" />
            <x-dck.kpi icone="bi-hourglass-split" ton="warn" :libelle="__('tickets.stats.pending')" :valeur="$s['pending']" />
            <x-dck.kpi icone="bi-check2-circle" ton="ok" :libelle="__('tickets.stats.resolved')" :valeur="$s['resolved']" />
            <x-dck.kpi icone="bi-archive" :libelle="__('tickets.stats.closed')" :valeur="$s['closed']" />
            <x-dck.kpi icone="bi-signpost-split" ton="warn" :libelle="__('tickets.stats.toOrient')" :valeur="$stats['to_orient']" />
        </div>

        {{-- Repartitions --}}
        <div class="dck-grid dck-grid--2">
            @foreach (['by_department' => 'byDepartment', 'by_service' => 'byService'] as $key => $title)
                <div class="dck-card">
                    <div class="tk-section">
                        <h3>{{ __('tickets.stats.' . $title) }}</h3>

                        @if (empty($stats[$key]))
                            <p class="text-dark-grey f-13 mb-0">@lang('tickets.stats.noData')</p>
                        @else
                            <table class="table f-13 mb-0">
                                <thead>
                                    <tr>
                                        <th>{{ $key === 'by_department' ? __('tickets.department') : __('tickets.service') }}</th>
                                        <th class="text-right" style="width:80px">@lang('tickets.stats.count')</th>
                                        <th style="width:40%">@lang('tickets.stats.share')</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @foreach ($stats[$key] as $row)
                                        <tr>
                                            <td>{{ $row['label'] }}</td>
                                            <td class="text-right">{{ $row['count'] }}</td>
                                            <td>
                                                <div class="tk-share">
                                                    <div class="tk-share__track"><div class="tk-share__bar" style="width: {{ $row['share'] }}%"></div></div>
                                                    <span class="f-12 text-dark-grey">{{ number_format($row['share'], 1, ',', ' ') }} %</span>
                                                </div>
                                            </td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        @endif
                    </div>
                </div>
            @endforeach
        </div>

    </div>
@endsection
