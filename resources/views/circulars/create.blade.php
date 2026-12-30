<x-app-layout>
    <x-slot name="header">
        <h2 class="pp-serif font-semibold text-xl pp-ink">{{ __('New circular') }}</h2>
    </x-slot>

    <div class="py-6 sm:py-12">
        <div class="pp-content-wrap">
            <form method="POST" action="{{ route('circulars.store') }}" class="pp-paper-card p-6 space-y-3">
                @csrf
                <p class="text-sm pp-muted">{{ __('A circular is a group. Every letter sent to it goes to all its members.') }}</p>
                <label for="name" class="pp-field-label">{{ __('Name') }}</label>
                <input id="name" name="name" type="text" class="pp-input w-full" value="{{ old('name') }}" maxlength="120" required autofocus>
                <x-input-error :messages="$errors->get('name')" />
                <button class="pp-btn pp-btn-solid">{{ __('Create circular') }}</button>
            </form>
        </div>
    </div>
</x-app-layout>
