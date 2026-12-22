<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="color-scheme" content="light dark">
    <title>@yield('title', 'Testigo')</title>
    <link rel="icon" href="{{ asset('lamp.svg') }}" type="image/svg+xml">
    <link rel="stylesheet" href="{{ asset('css/testigo.css') }}?v={{ filemtime(public_path('css/testigo.css')) }}">
    <script src="{{ asset('js/testigo.js') }}?v={{ filemtime(public_path('js/testigo.js')) }}" defer></script>
</head>
<body>
    <a class="skip" href="#main">{{ __('testigo.show.skip') }}</a>
    <header class="top">
        <a class="brand" href="{{ route('home') }}"><i class="lamp ignored" aria-hidden="true"></i>Testigo</a>
        <p>{{ __('testigo.tagline') }}</p>
        <a class="to-ai" href="{{ route('ai') }}" @if (request()->routeIs('ai')) aria-current="page" @endif>{{ __('testigo.ai.nav') }}</a>
        <nav aria-label="{{ __('testigo.show.language') }}">
            @foreach (['es' => 'Español', 'en' => 'English'] as $code => $name)
                <a href="{{ route('language', $code) }}" lang="{{ $code }}" @if (app()->getLocale() === $code) aria-current="true" @endif>{{ $name }}</a>
            @endforeach
        </nav>
    </header>
    <main id="main" tabindex="-1">
        @if (session('message'))
            <p class="message {{ session('sent') }}" role="status"><i class="lamp {{ session('sent', 'delivered') }}" aria-hidden="true"></i>{{ session('message') }}</p>
        @endif
        @yield('content')
    </main>
</body>
</html>
