@extends('ticket-client.layout')

@section('title', __('ticket-client.invalid.title'))

@section('content')
    <div class="tc-narrow">
        <section class="tc-card">
            <h1 class="tc-h1">@lang('ticket-client.invalid.title')</h1>
            <p class="tc-lead">@lang('ticket-client.invalid.' . $reason)</p>
            @if ($reason !== 'throttled')
                <a class="tc-btn" href="{{ route('ticket-client.link.form') }}">@lang('ticket-client.link.title')</a>
            @endif
        </section>
    </div>
@endsection
