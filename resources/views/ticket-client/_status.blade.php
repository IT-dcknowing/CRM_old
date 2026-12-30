@php($enum = \App\Enums\TicketStatus::tryFrom((string) $status))
<span class="tc-badge is-{{ $enum?->clientTone() ?? 'wait' }}">{{ $enum?->clientLabel() ?? $status }}</span>
