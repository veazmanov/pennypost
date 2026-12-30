<nav {{ $attributes->class(['pp-nav']) }}>
    <a href="{{ url('/') }}" class="pp-brand">
        <x-brand-name />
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
