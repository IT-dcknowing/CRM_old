{{--
    Badge de statut d'un ticket.

    Usage : <x-tickets.status :status="$ticket->status" />
    Accepte la valeur brute ou l'enum App\Enums\TicketStatus.
--}}
@props(['status'])

@php
    $enum = $status instanceof \App\Enums\TicketStatus ? $status : \App\Enums\TicketStatus::tryFrom((string) $status);
@endphp

@if ($enum)
    <span {{ $attributes->merge(['class' => 'dck-badge is-' . $enum->tone()]) }}>{{ $enum->label() }}</span>
@else
    <span class="dck-badge">{{ $status }}</span>
@endif
