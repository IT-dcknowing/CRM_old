@component('mail::message')
# @lang('email.hello'){{ $clientName ? ' ' . $clientName : '' }},

{{ __('ticket-client.notifications.' . $event . '.intro', ['reference' => $ticket->reference]) }}

@component('mail::panel')
**@lang('ticket-client.columns.reference') :** {{ $ticket->reference }}<br>
**@lang('ticket-client.columns.subject') :** {{ $ticket->subject }}<br>
@if ($ticket->application)
**@lang('ticket-client.columns.application') :** {{ $ticket->application }}<br>
@endif
**@lang('ticket-client.columns.status') :** {{ $status?->clientLabel() ?? $ticket->status }}
@endcomponent

@if ($reply)
**@lang('ticket-client.notifications.message')**

{!! $reply->safeMessage() !!}

@if ($files->isNotEmpty())
{{ trans_choice('ticket-client.notifications.files', $files->count(), ['count' => $files->count()]) }}
@endif
@endif

@if ($trackingUrl)
@component('mail::button', ['url' => $trackingUrl, 'themeColor' => '#111827'])
@lang('ticket-client.notifications.action')
@endcomponent

@lang('ticket-client.notifications.link_hint', ['days' => (int) config('tickets.client_link_days', 90)])
@endif

@lang('email.regards'),<br>
{{ $senderName }}
@endcomponent
