<x-guest-layout>
    <div x-data="{ submitting: false, sent: @js(session('status') === 'login-link-sent') }">
        <div x-show="sent" x-cloak>
            <div class="pp-stamp-badge text-sm mb-4">
                {{ __("Check your inbox — we've sent a link to log in.") }}
            </div>
            <p class="text-sm mb-4 break-words">Sent to <strong>{{ session('loginEmail') }}</strong>. The link expires in {{ trans_choice(':count minute|:count minutes', config('pennypost.login_link_minutes')) }}.</p>
            <p class="text-sm mb-4">If it hasn’t arrived, check your spam folder.</p>
            <form method="POST" action="{{ route('login.link') }}" class="mb-3" x-data="{ busy: false }" @submit="busy = true">
                @csrf
                <input type="hidden" name="email" value="{{ session('loginEmail') }}">
                <button class="pp-btn pp-btn-solid" :disabled="busy">Resend link</button>
            </form>
            <button type="button" @click="sent = false; $nextTick(() => $refs.email.select())" class="pp-btn pp-btn-ghost">
                {{ __('Try a different email') }}
            </button>
        </div>

        <div x-show="!sent" x-cloak>
            <h1 class="pp-serif text-2xl mb-3">{{ __('Log in') }}</h1>
            <p class="text-sm mb-4" style="color: var(--ink-soft);">
                {{ __("Enter your email and we'll send you a link to log in.") }}
            </p>

            <form method="POST" action="{{ route('login.link') }}" class="space-y-4"
                @submit="submitting = true">
                @csrf

                <div style="position:absolute;left:-9999px;" aria-hidden="true">
                    <label for="website">Leave this field empty</label>
                    <input type="text" name="website" id="website" tabindex="-1" autocomplete="off">
                </div>
                <div>
                    <x-input-label for="email" :value="__('Email')" />
                    <x-text-input id="email" x-ref="email" class="block mt-1 w-full" type="email" name="email" :value="old('email', session('loginEmail'))" required
                        autofocus autocomplete="username" />
                    <x-input-error :messages="$errors->get('email')" class="mt-2" />
                </div>

                <div class="flex items-center justify-end pt-2">
                    <x-primary-button x-bind:disabled="submitting">
                        <span x-show="!submitting" x-cloak class="inline-flex items-center gap-2">
                            {{ __('Continue with email') }}
                        </span>
                        <span x-show="submitting" x-cloak class="inline-flex items-center gap-2">
                            <span class="pp-spinner"></span>
                            {{ __('Sending…') }}
                        </span>
                    </x-primary-button>
                </div>
            </form>
        </div>
    </div>

    <p class="text-sm mt-6" style="color: var(--ink-soft);">
        {{ __('New here?') }}
        <a href="{{ route('register') }}" class="pp-link">{{ __('Create an account') }}</a>
    </p>
</x-guest-layout>