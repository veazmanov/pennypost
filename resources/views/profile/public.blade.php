<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">

<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">

    <link rel="apple-touch-icon" href="{{ asset('apple-touch-icon.png') }}">
    <title>{{ $profile->name }} — {{ config('app.name', 'Penny Post') }}</title>

    @vite('resources/css/app.css')
    <x-font-gate />
</head>

<body>
    <div class="pp-wrap">
        <x-public-nav />

        <main>
            <section class="pp-section pp-section-intro">
                <p class="pp-eyebrow">{{ __('Penny Post profile') }}</p>
                <h1 class="pp-h1 pp-serif">{{ $profile->name }}</h1>
                <p class="pp-lede">
                    {{ __('Member since :date.', ['date' => $profile->created_at->format('F Y')]) }}
                </p>

                @if (auth()->guest() || ! $profile->is(auth()->user()) || auth()->user()->can('journal'))
                    <a href="{{ route('messages.create', ['to_id' => $profile->id, 'to_name' => $profile->name]) }}"
                        class="pp-btn pp-btn-solid">
                        {{ __('Write to :name', ['name' => $profile->name]) }}
                        <x-icons.pen />
                    </a>
                @endif
            </section>
        </main>

        <x-site-footer />
    </div>
</body>

</html>
