@props(['title'])
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">

<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">

    <link rel="apple-touch-icon" href="{{ asset('apple-touch-icon.png') }}">
    <title>{{ $title }} — {{ config('app.name', 'Penny Post') }}</title>

    <link rel="preconnect" href="https://fonts.bunny.net">
    <link
        href="https://fonts.bunny.net/css?family=space-mono:400,700"
        rel="stylesheet" />

    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>

<body>
    <div class="pp-wrap">
        <nav class="pp-nav flex-wrap gap-4">
            <a href="{{ url('/') }}" class="pp-brand">
                <span class="pp-brand-mark">P</span>
                <span class="pp-brand-name pp-serif">Penny Post</span>
            </a>
            <div class="pp-navlinks">
                @auth
                    <a href="{{ route('correspondence.index') }}"
                        class="pp-btn pp-btn-solid">{{ __('My correspondence') }}</a>
                @else
                    <a href="{{ route('login') }}" class="pp-btn pp-btn-ghost">{{ __('Log in') }}</a>
                    <a href="{{ route('register') }}" class="pp-btn pp-btn-solid">{{ __('Sign up') }}</a>
                @endauth
            </div>
        </nav>

        <nav aria-label="About Penny Post" class="flex flex-wrap gap-6 border-b border-[var(--line)]">
            @foreach (['about' => 'About', 'schedule' => 'Schedule', 'faq' => 'FAQ'] as $route => $label)
                <a href="{{ route($route) }}" class="py-3" @if(request()->routeIs($route)) aria-current="page" style="text-decoration: underline; text-underline-offset: 6px;" @endif>{{ __($label) }}</a>
            @endforeach
        </nav>
        <main class="py-10 max-w-prose">
            <h1 class="pp-h1 pp-serif">{{ $title }}</h1>
            {{ $slot }}
        </main>

        <x-site-footer />
    </div>
</body>

</html>
