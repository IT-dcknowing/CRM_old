@component('mail::message')
# @lang('email.hello') {{ $client->name }},

@lang('ticket-client.mail.intro')

@component('mail::button', ['url' => $url, 'themeColor' => '#111827'])
@lang('ticket-client.mail.action')
@endcomponent

@lang('ticket-client.mail.validity', ['days' => $validDays])

@lang('ticket-client.mail.personal')

@lang('email.regards'),<br>
{{ $senderName }}
@endcomponent
