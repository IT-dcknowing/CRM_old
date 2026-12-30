<!doctype html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <meta name="referrer" content="no-referrer">
    <title>@yield('title', __('ticket-client.title')) — {{ $brandName }}</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link href="https://fonts.googleapis.com/css2?family=Public+Sans:wght@400;500;600;700&family=IBM+Plex+Mono:wght@500;600&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="{{ asset('css/ticket-client.css') }}?v={{ @filemtime(public_path('css/ticket-client.css')) }}">
</head>
<body>
<header class="tc-top">
    <div class="tc-top__in">
        @if ($brandLogo)
            <img src="{{ $brandLogo }}" alt="" class="tc-top__logo">
        @endif
        <div>
            <div class="tc-top__name">{{ $brandName }}</div>
            <div class="tc-top__space">@lang('ticket-client.space')</div>
        </div>
        @isset($client)
            <form method="POST" action="{{ route('ticket-client.logout') }}" class="tc-top__end">
                @csrf
                <button type="submit" class="tc-btn tc-btn--ghost">@lang('ticket-client.logout')</button>
            </form>
        @endisset
    </div>
</header>

<main class="tc-main">
    @yield('content')
</main>

<footer class="tc-foot">@lang('ticket-client.footer')</footer>
</body>
</html>
