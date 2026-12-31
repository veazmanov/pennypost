@props(['leftCircular' => null])
<div class="relative mt-6 mx-auto w-fit max-w-full">
    <div class="inline-flex items-baseline max-w-full">
        <label for="recipient_name" class="pp-serif shrink-0 italic pp-letter-text mr-3">{{ __('To') }}</label>
        {{-- The hidden copy of the name sizes the grid cell, so the input grows with what's typed. --}}
        {{-- The negative margin offsets the room kept for the cursor, so "To" and the name stay centred. --}}
        <span class="inline-grid min-w-0 -mr-2">
            <span aria-hidden="true"
                class="pp-input-line pp-input-line--flush pp-serif uppercase [grid-area:1/1] invisible whitespace-pre pr-[1ch]" :class="query || 'min-w-56'"
                x-text="query || ' '"></span>
            {{-- Enter here must never submit: the form's default intent is a draft, so it would quietly save an unaddressed one. --}}
            <input id="recipient_name" placeholder=" " name="recipient_name" type="text" size="1" autocomplete="off"
                class="pp-input-line pp-input-line--flush pp-serif uppercase [grid-area:1/1] min-w-0"
                x-ref="recipient" :value="query" @input="query = $event.target.value; search()"
                role="combobox" aria-autocomplete="list" aria-controls="recipient-options"
                :aria-expanded="open" :aria-activedescendant="active >= 0 ? 'recipient-' + active : null"
                @keydown.down.prevent="moveOption(1)" @keydown.up.prevent="moveOption(-1)"
                @keydown.escape.stop="dismissSearch()" @blur="dismissSearch()"
                @keydown.enter.prevent="if (open && active >= 0) select(results[active])">
        </span>
    </div>
    <input type="hidden" name="recipient_id" x-model="recipientId">
    <input type="hidden" name="circular_id" x-model="circularId">

    <x-recipient-options class="mt-1 left-1/2 -translate-x-1/2 w-max min-w-full sm:min-w-80 max-w-[calc(100vw-2rem)]" />

    <p x-show="recipientProblem" x-cloak x-text="recipientProblem" role="alert"
        class="mt-2 text-sm text-[var(--error-red)]"></p>
    @error('recipient_id')
        <p class="mt-2 text-sm text-[var(--error-red)]">{{ $message }}</p>
    @enderror
    @if ($leftCircular)
        <p class="mt-2 text-sm text-[var(--error-red)]" x-show="!hasRecipient()">{{ __("You're no longer in “:name”, so this letter needs a new recipient.", ['name' => $leftCircular->name]) }}</p>
    @endif
    @if (session('recipientWarning'))
        <p class="mt-2 text-sm text-[var(--error-red)]">{{ session('recipientWarning') }}</p>
    @endif
</div>
