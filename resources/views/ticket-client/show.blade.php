@extends('ticket-client.layout')

@section('title', $ticket->reference)

@section('content')
    <a class="tc-back" href="{{ route('ticket-client.dashboard') }}">&larr; @lang('ticket-client.back')</a>

    <div class="tc-head">
        <div>
            <div class="tc-ref">{{ $ticket->reference }}</div>
            <h1 class="tc-h1">{{ $ticket->subject }}</h1>
        </div>
        @include('ticket-client._status', ['status' => $ticket->status])
    </div>

    @if ($status === \App\Enums\TicketStatus::Pending)
        <div class="tc-alert is-warn">@lang('ticket-client.show.pending_hint')</div>
    @endif

    <div class="tc-grid">
        <section>
            <h2 class="tc-h2">@lang('ticket-client.show.conversation')</h2>

            @foreach ($replies as $reply)
                @php($fromClient = (int) $reply->user_id === (int) $client->id)
                <article class="tc-msg {{ $fromClient ? '' : 'is-team' }}">
                    <div class="tc-msg__head">
                        <span class="tc-msg__who">
                            @if ($loop->first && $fromClient)
                                @lang('ticket-client.show.request')
                            @elseif ($fromClient)
                                @lang('ticket-client.show.you')
                            @else
                                @lang('ticket-client.show.team', ['name' => $brandName])
                            @endif
                        </span>
                        <span class="tc-muted">{{ $reply->created_at?->timezone($tz)->format('d/m/Y H:i') }}</span>
                    </div>
                    <div class="tc-msg__body">{!! $reply->safeMessage() !!}</div>
                    @if ($reply->files->isNotEmpty())
                        <div class="tc-msg__files">
                            @foreach ($reply->files as $file)
                                @include('ticket-client._file', ['file' => $file])
                            @endforeach
                        </div>
                    @endif
                </article>
            @endforeach

            @if ($replies->count() <= 1)
                <p class="tc-muted">@lang('ticket-client.show.no_replies')</p>
            @endif
        </section>

        <aside>
            <section class="tc-card">
                <h2 class="tc-h2">@lang('ticket-client.show.details')</h2>
                <dl class="tc-dl">
                    <dt>@lang('ticket-client.columns.reference')</dt>
                    <dd class="tc-ref">{{ $ticket->reference }}</dd>
                    @if ($ticket->application)
                        <dt>@lang('ticket-client.columns.application')</dt>
                        <dd>{{ $ticket->application }}</dd>
                    @endif
                    @if ($ticket->service)
                        <dt>@lang('ticket-client.columns.service')</dt>
                        <dd>{{ $ticket->service->label }}</dd>
                    @endif
                    <dt>@lang('ticket-client.columns.submitted_at')</dt>
                    <dd>{{ $ticket->created_at?->timezone($tz)->format('d/m/Y H:i') }}</dd>
                    <dt>@lang('ticket-client.columns.updated_at')</dt>
                    <dd>{{ $ticket->updated_at?->timezone($tz)->format('d/m/Y H:i') }}</dd>
                </dl>
            </section>

            <section class="tc-card">
                <h2 class="tc-h2">@lang('ticket-client.show.history')</h2>
                <ul class="tc-list">
                    @foreach ($activities as $activity)
                        <li>{{ $activity['text'] }}<small>{{ $activity['at']?->timezone($tz)->format('d/m/Y H:i') }}</small></li>
                    @endforeach
                </ul>
            </section>
        </aside>
    </div>
@endsection
