<div class="mt-6">
    <template x-if="enclosureUrls.length === 0">
        <button type="button" @click="enclosureUrls.push('')"
            class="pp-mono text-xs" style="color: var(--ink-soft); background: none; border: none; padding: 0; cursor: pointer; text-decoration: underline; text-underline-offset: 3px;">
            {{ __('+ Enclose a link') }}
        </button>
    </template>

    <div x-show="enclosureUrls.length > 0" x-cloak class="pp-card p-4 sm:p-6">
        <x-input-label :value="__('Enclosed')" />

        <div class="mt-1 space-y-2">
            <template x-for="(url, index) in enclosureUrls" :key="index">
                <div>
                    <div class="flex items-center gap-2">
                        <span x-show="enclosureUrls.length > 1" x-cloak x-text="'#' + (index + 1)"
                            class="pp-mono text-xs shrink-0" style="color: var(--ink-soft); width: 1.5rem;"></span>
                        <input type="url" :name="`enclosures[${index}]`" form="letter-form" placeholder="https://…"
                            x-model="enclosureUrls[index]" @keydown.enter.prevent class="pp-enclosure-input flex-1">
                        <button type="button" @click="enclosureUrls.splice(index, 1)"
                            class="pp-mono text-xs shrink-0"
                            style="color: var(--ink-soft); background: none; border: none; cursor: pointer;"
                            aria-label="{{ __('Remove this link') }}">
                            {{ __('×') }}
                        </button>
                    </div>
                    <p x-show="Array.from(url ?? '').length > {{ config('pennypost.max_enclosure_length') }}" class="pp-error" role="alert">
                        Links must be {{ config('pennypost.max_enclosure_length') }} characters or fewer.
                    </p>
                </div>
            </template>
        </div>

        <button type="button" @click="enclosureUrls.push('')"
            x-show="enclosureUrls.length < {{ config('pennypost.max_enclosures') }}"
            class="pp-mono text-xs mt-3" style="color: var(--ink-soft); background: none; border: none; padding: 0; cursor: pointer; text-decoration: underline; text-underline-offset: 3px;">
            {{ __('+ Add another link') }}
        </button>

        @error('enclosures')
            <p class="mt-2 text-sm text-[var(--error-red)]">{{ $message }}</p>
        @enderror
        @error('enclosures.*')
            <p class="mt-2 text-sm text-[var(--error-red)]">{{ $message }}</p>
        @enderror
    </div>
</div>
