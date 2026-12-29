{{--
    Onglet « Tickets » de la fiche client : demandes recues du Portail
    Clients, limitees au perimetre de l'utilisateur (TicketAccess).
--}}
<link rel="stylesheet" href="{{ asset('css/tickets.css') }}?v={{ @filemtime(public_path('css/tickets.css')) }}">

@php
    $actifs = $tickets->filter(fn ($t) => \App\Enums\TicketStatus::tryFrom($t->status)?->isActive());
@endphp

<div class="dck-front">
    <div class="dck-grid dck-grid--3 mb-3">
        <x-dck.kpi icone="bi-inbox" :libelle="__('tickets.stats.total')" :valeur="$tickets->count()" />
        <x-dck.kpi icone="bi-arrow-repeat" ton="info" :libelle="__('tickets.stats.in_progress')" :valeur="$actifs->count()" />
        <x-dck.kpi icone="bi-check2-circle" ton="ok" :libelle="__('tickets.stats.resolved')" :valeur="$tickets->count() - $actifs->count()" />
    </div>

    <div class="dck-card">
        @if ($tickets->isEmpty())
            <div class="tk-section"><p class="text-dark-grey f-13 mb-0">@lang('tickets.stats.noData')</p></div>
        @else
            <div class="table-responsive">
                <table class="table table-hover f-13 mb-0">
                    <thead>
                        <tr>
                            <th>@lang('tickets.reference')</th>
                            <th>@lang('tickets.subject')</th>
                            <th>@lang('tickets.service')</th>
                            <th>@lang('tickets.department')</th>
                            <th>@lang('tickets.agent')</th>
                            <th>@lang('tickets.status')</th>
                            <th>@lang('tickets.receivedAt')</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($tickets as $ticket)
                            <tr>
                                <td><a href="{{ route('tickets.show', $ticket->ticket_number) }}" class="dck-ref">{{ $ticket->reference ?: '#' . $ticket->ticket_number }}</a></td>
                                <td><a href="{{ route('tickets.show', $ticket->ticket_number) }}" class="text-darkest-grey">{{ str($ticket->subject)->limit(60) }}</a></td>
                                <td>{{ $ticket->service?->label ?? '--' }}</td>
                                <td>{{ $ticket->department?->team_name ?? __('tickets.noDepartment') }}</td>
                                <td>{{ $ticket->agent?->name ?? __('tickets.notAssigned') }}</td>
                                <td><x-tickets.status :status="$ticket->status" /></td>
                                <td><span class="dck-date">{{ $ticket->created_at?->timezone(company()->timezone)->translatedFormat(company()->date_format) }}</span></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </div>
</div>
