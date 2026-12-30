<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">

<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">

    <title>{{ config('app.name', 'Penny Post') }}</title>

    <link rel="preload" href="{{ Vite::asset('resources/fonts/et-book/et-book-roman-line-figures.woff2') }}" as="font"
        type="font/woff2" crossorigin>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>

<body class="antialiased">
    <div class="min-h-screen flex flex-col items-center">
        <main class="flex-1 w-full flex flex-col sm:justify-center items-center pt-6 sm:pt-0">
            <a href="/" class="pp-brand mb-6">
                <x-brand-name />
            </a>

            <div class="w-full sm:max-w-md px-6 py-8 pp-letter-card">
                {{ $slot }}
            </div>
        </main>
        <x-site-footer />
    </div>
</body>

</html>