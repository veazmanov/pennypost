@props(['title'])
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">

<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">

    <link rel="apple-touch-icon" href="{{ asset('apple-touch-icon.png') }}">
    <title>{{ $title }} — {{ config('app.name', 'Penny Post') }}</title>

    @vite('resources/css/app.css')
    <x-font-gate />
</head>

<body>
    <div class="pp-wrap">
        <x-public-nav class="flex-wrap gap-4" />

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
