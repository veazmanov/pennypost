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

    <ul id="recipient-options" role="listbox" x-show="open" x-cloak
        class="absolute z-10 mt-1 left-1/2 -translate-x-1/2 w-max min-w-full sm:min-w-80 max-w-[calc(100vw-2rem)] max-h-60 overflow-y-auto bg-[var(--paper-card)] border border-[var(--line)] shadow-lg">
        <template x-for="(user, index) in results" :key="(user.circular ? 'circular-' : '') + user.id">
            <li role="option" :id="'recipient-' + index" :aria-selected="active === index"
                @mousedown.prevent @click="select(user)" :class="active === index && 'underline font-bold'"
                class="px-4 py-3 break-words hover:underline cursor-pointer">
                <span x-text="user.name"></span>
                <span class="text-sm"><span class="opacity-40" x-text="user.circular ? '' : user.username ? '@' : '#'"></span><span x-text="user.circular ? '(circular)' : user.username || user.id"></span></span>
            </li>
        </template>
    </ul>
    <p class="text-sm" role="status" x-text="searchStatus"></p>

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
