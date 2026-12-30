@extends('ticket-client.layout')

@section('title', __('ticket-client.link.title'))

@section('content')
    <div class="tc-narrow">
        @if (session('ticket_client_notice'))
            <div class="tc-alert">{{ session('ticket_client_notice') }}</div>
        @endif

        <section class="tc-card">
            <h1 class="tc-h1">@lang('ticket-client.link.title')</h1>
            <p class="tc-lead">@lang('ticket-client.link.intro')</p>

            <form method="POST" action="{{ route('ticket-client.link.request') }}">
                @csrf
                <label class="tc-field">
                    <span>{{ ucfirst(__('ticket-client.link.email')) }}</span>
                    <input class="tc-input" type="email" name="email" value="{{ old('email') }}" required maxlength="191" autocomplete="email">
                    @error('email')<div class="tc-error">{{ $message }}</div>@enderror
                </label>
                <button type="submit" class="tc-btn">@lang('ticket-client.link.submit')</button>
            </form>
        </section>
    </div>
@endsection
