@extends('ticket-client.layout')

@section('content')
    <h1 class="tc-h1">@lang('ticket-client.dashboard.hello', ['name' => $client->name])</h1>
    <p class="tc-lead">@lang('ticket-client.dashboard.intro')</p>

    <div class="tc-kpis">
        <div class="tc-kpi">
            <div class="tc-kpi__label">@lang('ticket-client.dashboard.total')</div>
            <div class="tc-kpi__value">{{ $counts['total'] }}</div>
        </div>
        <div class="tc-kpi">
            <div class="tc-kpi__label">@lang('ticket-client.dashboard.active')</div>
            <div class="tc-kpi__value">{{ $counts['active'] }}</div>
        </div>
        <div class="tc-kpi">
            <div class="tc-kpi__label">@lang('ticket-client.dashboard.done')</div>
            <div class="tc-kpi__value">{{ $counts['done'] }}</div>
        </div>
    </div>

    <div class="tc-grid">
        <section class="tc-card">
            <h2 class="tc-h2">@lang('ticket-client.dashboard.requests')</h2>

            @if ($tickets->isEmpty())
                <p class="tc-muted">@lang('ticket-client.dashboard.no_requests')</p>
            @else
                <table class="tc-table">
                    <thead>
                    <tr>
                        <th>@lang('ticket-client.columns.reference')</th>
                        <th>@lang('ticket-client.columns.subject')</th>
                        <th>@lang('ticket-client.columns.submitted_at')</th>
                        <th>@lang('ticket-client.columns.status')</th>
                        <th>@lang('ticket-client.columns.updated_at')</th>
                    </tr>
                    </thead>
                    <tbody>
                    @foreach ($tickets as $ticket)
                        <tr>
                            <td><a class="tc-ref" href="{{ route('ticket-client.show', $ticket->reference) }}">{{ $ticket->reference }}</a></td>
                            <td data-label="@lang('ticket-client.columns.subject')">
                                <a href="{{ route('ticket-client.show', $ticket->reference) }}"><span class="tc-subject">{{ $ticket->subject }}</span></a>
                                @if ($ticket->application || $ticket->service)
                                    <small class="tc-muted" style="display:block">{{ $ticket->application ?: $ticket->service->label }}</small>
                                @endif
                            </td>
                            <td data-label="@lang('ticket-client.columns.submitted_at')">{{ $ticket->created_at?->timezone($tz)->format('d/m/Y') }}</td>
                            <td>@include('ticket-client._status', ['status' => $ticket->status])</td>
                            <td data-label="@lang('ticket-client.columns.updated_at')">{{ $ticket->updated_at?->timezone($tz)->format('d/m/Y H:i') }}</td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>

                @if ($tickets->hasPages())
                    <div class="tc-pager">
                        @if (!$tickets->onFirstPage())
                            <a class="tc-btn tc-btn--ghost" href="{{ $tickets->previousPageUrl() }}">&larr;</a>
                        @endif
                        <span class="tc-muted" style="align-self:center">{{ $tickets->currentPage() }} / {{ $tickets->lastPage() }}</span>
                        @if ($tickets->hasMorePages())
                            <a class="tc-btn tc-btn--ghost" href="{{ $tickets->nextPageUrl() }}">&rarr;</a>
                        @endif
                    </div>
                @endif
            @endif
        </section>

        <div>
            <section class="tc-card">
                <h2 class="tc-h2">@lang('ticket-client.dashboard.activity')</h2>
                @if ($activities->isEmpty())
                    <p class="tc-muted">@lang('ticket-client.dashboard.no_activity')</p>
                @else
                    <ul class="tc-list">
                        @foreach ($activities as $activity)
                            <li>
                                {{ $activity['text'] }}
                                <small>
                                    @isset($references[$activity['ticket_id']])
                                        <a class="tc-ref" href="{{ route('ticket-client.show', $references[$activity['ticket_id']]) }}">{{ $references[$activity['ticket_id']] }}</a> ·
                                    @endisset
                                    {{ $activity['at']?->timezone($tz)->format('d/m/Y H:i') }}
                                </small>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </section>

            <section class="tc-card">
                <h2 class="tc-h2">@lang('ticket-client.dashboard.documents')</h2>
                @if ($documents->isEmpty())
                    <p class="tc-muted">@lang('ticket-client.dashboard.no_documents')</p>
                @else
                    <ul class="tc-list">
                        @foreach ($documents as $file)
                            <li>@include('ticket-client._file', ['file' => $file, 'caption' => $file->ticket_reference])</li>
                        @endforeach
                    </ul>
                @endif
            </section>
        </div>
    </div>
@endsection
