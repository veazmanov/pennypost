<x-app-layout>
    <x-slot name="header">
        <h2 class="pp-serif font-semibold text-xl" style="color: var(--ink);">
            {{ __('Preferences') }}
        </h2>
    </x-slot>

    <div class="py-12">
        <div class="max-w-7xl mx-auto sm:px-6 lg:px-8 space-y-6">
            <div class="p-4 sm:p-8 pp-letter-card">
                <div class="max-w-xl">
                    @include('profile.partials.update-profile-information-form')
                </div>
            </div>

            <form method="post" action="{{ route('journal.preference') }}" class="p-4 sm:p-8 pp-letter-card">
                @csrf
                @method('PATCH')
                <div class="max-w-xl space-y-3">
                    <input type="hidden" name="enabled" value="0">
                    <label class="inline-flex items-center gap-2 cursor-pointer">
                        <input type="checkbox" class="pp-checkbox" name="enabled" value="1" @checked($user->journal_enabled)>
                        <span class="pp-serif text-lg">Enable private journal</span>
                    </label>
                    <p class="text-sm" style="color:var(--ink-soft)">Keep daily notes and mark passages for letters. Turning this on moves letters to yourself into your journal immediately, including any still in the post. Turning it off hides your notes and restores scheduled delivery for new letters to yourself.</p>
                    <button class="pp-btn pp-btn-solid">Save journal preference</button>
                    @if (session('status') === 'journal-updated')
                        <span role="status">{{ $user->journal_enabled ? 'Journal enabled.' : 'Journal hidden.' }}</span>
                    @endif
                </div>
            </form>

            <div class="p-4 sm:p-8 pp-letter-card">
                <div class="max-w-xl">
                    <h2 class="text-lg pp-serif font-medium" style="color: var(--ink);">
                        {{ __('Download your data') }}
                    </h2>
                    <p class="mt-1 text-sm" style="color: var(--ink-soft);">
                        {{ __('Get a copy of your account information and every letter you\'ve sent, received, or drafted, in a portable JSON file.') }}
                    </p>
                    <a href="{{ route('profile.export') }}" class="pp-btn pp-btn-ghost mt-4 inline-flex">
                        {{ __('Download my data') }}
                    </a>
                </div>
            </div>

            <div class="p-4 sm:p-8 pp-letter-card">
                <div class="max-w-xl">
                    <h2 class="text-lg pp-serif font-medium" style="color: var(--ink);">
                        {{ __('Download as PDF') }}
                    </h2>
                    <p class="mt-1 text-sm" style="color: var(--ink-soft);">
                        {{ __('Get your correspondence as a printable PDF, formatted like the letters themselves.') }}
                    </p>
                    <button type="button" disabled title="{{ __('Coming soon!') }}" class="pp-btn pp-btn-ghost mt-4 inline-flex">
                        {{ __('Download as PDF') }}
                    </button>
                </div>
            </div>

            <div class="p-4 sm:p-8 pp-letter-card">
                <div class="max-w-xl">
                    @include('profile.partials.delete-user-form')
                </div>
            </div>
        </div>

    </div>

</x-app-layout>
