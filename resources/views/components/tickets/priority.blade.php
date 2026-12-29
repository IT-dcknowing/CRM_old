{{--
    Badge de priorite d'un ticket.

    Usage : <x-tickets.priority :priority="$ticket->priority" />
--}}
@props(['priority'])

@php
    $enum = $priority instanceof \App\Enums\TicketPriority ? $priority : \App\Enums\TicketPriority::tryFrom((string) $priority);
@endphp

@if ($enum)
    <span {{ $attributes->merge(['class' => 'dck-badge' . ($enum->tone() ? ' is-' . $enum->tone() : '')]) }}>{{ $enum->label() }}</span>
@else
    <span class="dck-badge">{{ $priority ?: '--' }}</span>
@endif
