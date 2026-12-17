<x-app-layout>
    <x-slot name="header">
        {{-- With no back link there's nothing left in here on phones, so the header hides itself there. --}}
        <div @class(['pp-compose-header', 'pp-compose-header--bare' => ! $backTo])
            style="display: grid; grid-template-columns: 1fr auto; align-items: center; gap: 16px;">
            <div>
                @if ($backTo)
                    <a href="{{ route('correspondence.show', $backTo) }}" class="pp-mono text-xs block"
                        style="color: var(--ink-soft); text-decoration: none;"
                        onmouseover="this.style.color='var(--ink)'"
                        onmouseout="this.style.color='var(--ink-soft)'">
                        ← {{ __('Back') }}
                    </a>
                @endif
            </div>

            {{-- On phones these move to the sticky bar at the foot of the letter. --}}
            <div class="hidden sm:flex items-center gap-3" x-data="{ submitting: false, toSelf: false }" @journal-mode.window="toSelf = $event.detail"
                x-on:letter-submitting.window="submitting = true">
                <button type="button" @click="$dispatch('toggle-fullscreen')" class="pp-btn pp-btn-ghost"
                    :disabled="submitting">
                    {{ __('Full screen') }}
                </button>
                <button type="button" class="pp-btn pp-btn-ghost" :disabled="submitting"
                    @click="document.getElementById('intent-field').value = 'draft'; document.getElementById('letter-form').requestSubmit();">
                    {{ __('Save draft') }}
                </button>
                <button type="button" @click="$dispatch('request-send')" class="pp-btn pp-btn-solid"
                    style="padding: 11px 28px; font-size: 15px;" :disabled="submitting">
                    <span x-text="toSelf ? 'Save to journal' : 'Seal &amp; send'">Seal &amp; send</span>
                </button>
            </div>
        </div>
    </x-slot>

    <div class="py-6 sm:py-12">
        @php
            $compose = [
                'letter' => [
                    'authorId' => auth()->user()->journal_enabled ? auth()->id() : null,
                    'id' => $letter->id,
                    'body' => old('body', $letter->body ?? ''),
                    'recipientId' => old('recipient_id', $letter->recipient_id ?? request('to_id', '')),
                    'recipientName' => old('recipient_name', $letter->recipient->name ?? request('to_name', '')),
                    'enclosures' => old('enclosures', $letter->enclosures ?? []),
                    'updatedAt' => $letter->updated_at?->getTimestampMs(),
                ],
                'hasOldInput' => session()->hasOldInput(),
                'storageKeyPrefix' => 'pp-letter:'.auth()->id().':',
                'urls' => [
                    'form' => $letter->exists ? route('messages.update', $letter) : route('messages.store'),
                    'autosave' => $letter->exists ? route('messages.autosave.update', $letter) : route('messages.autosave.store'),
                    'search' => route('users.search'),
                    'csrfToken' => route('csrf-token'),
                ],
                'messages' => [
                    'saving' => __('Saving…'),
                    'saveFailed' => __("Couldn't save to the server — kept in this browser for now. Still trying."),
                    'savedAt' => __('Draft saved at :time'),
                    'recipientNotFound' => __("We couldn't find that person — pick them from the suggestions before sending."),
                    'recipientMissing' => __('Who is this letter to? Type their name and pick them from the suggestions.'),
                    'bodyEmpty' => __('Your letter is empty — write something before sealing it.'),
                ],
            ];
        @endphp
        <div class="pp-content-wrap" x-data="compose(@js($compose))"
            x-on:toggle-fullscreen.window="fullscreen = !fullscreen"
            x-on:request-send.window="requestSend()"
            x-on:keydown.escape.window="if (fullscreen) fullscreen = false">

            <div x-show="fullscreen" x-cloak class="mb-6">
                <button type="button" @click="fullscreen = false" class="pp-mono text-xs"
                    style="color: var(--ink-soft); background: none; border: none; padding: 0; cursor: pointer; text-decoration: underline; text-underline-offset: 3px;">
                    {{ __('← Exit full screen') }}
                </button>
            </div>

            @if (session('status') === 'send-failed' || $errors->has('session'))
                <div class="pp-banner mb-4" role="alert"
                    style="flex-direction: column; align-items: flex-start; margin-top: 0; border-color: var(--error-red); color: var(--error-red);">
                    @if (session('status') === 'send-failed')
                        <strong>{{ __('Your letter was NOT sent. It\'s been saved as a draft.') }}</strong>
                    @endif
                    <ul class="text-sm" style="margin: 0; padding-left: 1.25rem; list-style: disc;">
                        @foreach (array_unique($errors->all()) as $error)
                            <li>{{ $error }}</li>
                        @endforeach
                    </ul>
                </div>
            @endif

            <div x-show="restoredLocally" x-cloak class="pp-banner mb-4" style="margin-top: 0;">
                <span>{{ __('Restored unsaved text from this browser.') }}</span>
                <button type="button" @click="discardLocal()" class="pp-mono text-xs"
                    style="color: inherit; background: none; border: none; padding: 0; cursor: pointer; text-decoration: underline; text-underline-offset: 3px;">
                    {{ __('discard') }}
                </button>
            </div>

            @if (session('status') === 'draft-saved')
                @php
                    $cutoffAt = \App\Models\Message::cutoffFor($nextBatch);
                    $totalMinutes = max(0, (int) now()->diffInMinutes($cutoffAt));
                    $daysRemaining = intdiv($totalMinutes, 1440);
                    $hoursRemaining = intdiv($totalMinutes % 1440, 60);
                    $minutesRemaining = $totalMinutes % 60;

                    $timeRemaining = match (true) {
                        $totalMinutes < 60 => trans_choice(':count minute|:count minutes', $minutesRemaining, ['count' => $minutesRemaining]),
                        $daysRemaining === 0 => trans_choice(':count hour|:count hours', $hoursRemaining, ['count' => $hoursRemaining]),
                        default => trans_choice(':count day|:count days', $daysRemaining, ['count' => $daysRemaining]),
                    };
                @endphp
                <div class="pp-stamp-badge text-sm mb-4" x-show="!toSelf">
                    {{ __('Draft saved. You have :time to send it in order to have your mail arrive :delivery.', [
                        'time' => $timeRemaining,
                        'delivery' => \App\Models\Message::humanDayLabel($nextBatch),
                    ]) }}
                </div>
            @endif

            <div class="pp-letter-plain pp-letter-bleed px-4 py-6 sm:p-12" :class="{ 'pp-editor-fullscreen': fullscreen }">
                <form id="letter-form" method="POST" x-ref="form"
                    action="{{ $letter->exists ? route('messages.update', $letter) : route('messages.store') }}"
                    :action="formAction" @submit="onSubmit($event)">
                    @csrf
                    <input type="hidden" name="intent" id="intent-field" value="draft">
                    {{-- Bound rather than @method, because an autosave can turn a new letter into a draft. --}}
                    <input type="hidden" name="_method" value="PUT" :disabled="!draftId" @disabled(! $letter->exists)>

                    <div class="text-right">
                        <p class="pp-serif" style="color: var(--ink-soft);">
                            {{ now()->format('j F Y') }}
                        </p>
                    </div>

                    <div class="relative mt-6 mx-auto w-fit max-w-full">
                        <div class="inline-flex items-baseline max-w-full">
                            <label for="recipient_name" class="pp-serif shrink-0 italic"
                                style="color: var(--ink); font-size: 1.25rem; line-height: 1.75; margin-right: 0.75rem;">{{ __('To') }}</label>
                            {{-- The hidden copy of the name sizes the grid cell, so the input grows with what's typed. --}}
                            <span class="inline-grid min-w-0">
                                <span aria-hidden="true"
                                    class="pp-input-line pp-input-line--flush pp-serif uppercase [grid-area:1/1] invisible whitespace-pre min-w-56 pr-[1ch]"
                                    x-text="query || ' '"></span>
                                {{-- Enter here must never submit: the form's default intent is a draft, so it would quietly save an unaddressed one. --}}
                                <input id="recipient_name" placeholder=" " name="recipient_name" type="text" autocomplete="off"
                                    class="pp-input-line pp-input-line--flush pp-serif uppercase [grid-area:1/1] min-w-0"
                                    x-ref="recipient" x-model="query" @input="search()"
                                    @keydown.enter.prevent="if (open && results.length) select(results[0])">
                            </span>
                        </div>
                        <input type="hidden" name="recipient_id" x-model="recipientId">

                        <ul x-show="open" x-cloak @click.outside="open = false"
                            class="absolute z-10 mt-1 w-64 bg-[var(--paper-card)] border border-[var(--line)] shadow-lg divide-y divide-[var(--line)]">
                            <template x-for="user in results" :key="user.id">
                                <li @click="select(user)"
                                    class="px-4 py-2 text-sm text-[var(--ink)] hover:bg-[var(--paper)] cursor-pointer"
                                    x-text="user.name"></li>
                            </template>
                        </ul>

                        <p x-show="recipientProblem" x-cloak x-text="recipientProblem" role="alert"
                            class="mt-2 text-sm text-[var(--error-red)]"></p>
                        @error('recipient_id')
                            <p class="mt-2 text-sm text-[var(--error-red)]">{{ $message }}</p>
                        @enderror
                        @if (session('recipientWarning'))
                            <p class="mt-2 text-sm text-[var(--error-red)]">{{ session('recipientWarning') }}</p>
                        @endif
                    </div>

                    <div class="mt-8">
                        <label for="body" class="sr-only">{{ __('Your letter') }}</label>
                        <textarea id="body" name="body" rows="10"
                            maxlength="{{ config('pennypost.max_letter_length') }}"
                            x-ref="body" x-model="body"
                            class="pp-textarea-plain pp-serif mt-3 text-[1.25rem] leading-[1.75]"></textarea>
                        <p x-show="bodyProblem" x-cloak x-text="bodyProblem" role="alert"
                            class="mt-2 text-sm text-[var(--error-red)]"></p>
                        @error('body')
                            <p class="mt-2 text-sm text-[var(--error-red)]">{{ $message }}</p>
                        @enderror
                    </div>

                    <div class="mt-8 text-right">
                        <p class="pp-serif" style="color: var(--ink); font-size: 1.25rem; line-height: 1.75;">
                            [{{ auth()->user()->name }}]
                        </p>
                    </div>
                </form>
            </div>

            @can('journal')
                @include('messages.journal')
            @endcan
            <div class="pp-compose-meta">
                @can('journal')
                <p x-show="toSelf" x-cloak class="pp-mono text-xs">Saved immediately to your private journal when you choose Save to journal.</p>
                @endcan
                <div x-show="!toSelf">
                    <p class="pp-mono text-xs" style="color: var(--ink-soft); margin: 0;">
                        {{ __('Sending is final — letters can\'t be unsent or edited once sealed.') }}
                    </p>
                    {{-- Formatted in the browser so it shows in the writer's own time zone. --}}
                    <p class="pp-mono text-xs" style="color: var(--ink-soft); margin: 0;"
                        x-data="{ arrivesAt: new Date('{{ $nextBatch->toIso8601String() }}') }">
                        {{ __('Seal now and it arrives') }}
                        <span x-text="arrivesAt.toLocaleString(undefined, {
                            weekday: 'long', day: 'numeric', month: 'long', hour: '2-digit', minute: '2-digit', timeZoneName: 'short',
                        })">{{ $nextBatch->utc()->format('l j F, H:i') }} UTC</span>
                    </p>
                </div>
                <p class="pp-mono text-xs" style="margin: 0;" role="status" x-text="saveStatus()"
                    :style="{ color: saveState === 'failed' ? 'var(--error-red)' : 'var(--ink-soft)' }"></p>
            </div>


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
                        </template>
                    </div>

                    <button type="button" @click="enclosureUrls.push('')"
                        class="pp-mono text-xs mt-3" style="color: var(--ink-soft); background: none; border: none; padding: 0; cursor: pointer; text-decoration: underline; text-underline-offset: 3px;">
                        {{ __('+ Add another link') }}
                    </button>

                    @error('enclosures')
                        <p class="mt-2 text-sm text-[var(--error-red)]">{{ $message }}</p>
                    @enderror
                    @error('enclosures.*')
                        <p class="mt-2 text-sm text-[var(--error-red)]">{{ __('One of those links doesn\'t look right.') }}</p>
                    @enderror
                </div>
            </div>

            <div x-show="fullscreen" x-cloak class="hidden sm:flex justify-end gap-3 mt-6 pt-6"
                style="border-top: 1px solid var(--line);">

                <button type="button" class="pp-btn pp-btn-ghost" :disabled="submitting"
                    @click="document.getElementById('intent-field').value = 'draft'; document.getElementById('letter-form').requestSubmit();">
                    {{ __('Save draft') }}
                </button>
                <button type="button" @click="$dispatch('request-send')" class="pp-btn pp-btn-solid"
                    :disabled="submitting">
                    <span x-text="toSelf ? 'Save to journal' : 'Seal &amp; send'">Seal &amp; send</span>
                </button>
            </div>

            {{-- Phones only: stays at the bottom of the screen while the letter scrolls under it. --}}
            <div class="pp-compose-actions sm:hidden">
                <button type="button" class="pp-btn pp-btn-ghost" :disabled="submitting"
                    @click="document.getElementById('intent-field').value = 'draft'; document.getElementById('letter-form').requestSubmit();">
                    {{ __('Save draft') }}
                </button>
                <button type="button" @click="$dispatch('request-send')" class="pp-btn pp-btn-solid flex-1"
                    :disabled="submitting">
                    <span x-text="toSelf ? 'Save to journal' : 'Seal &amp; send'">Seal &amp; send</span>
                </button>
            </div>
            <x-modal name="confirm-send" :show="false" maxWidth="md">
                <div class="p-6 sm:p-8">
                    <h2 class="pp-serif text-lg font-medium" style="color: var(--ink);">
                        {{ __('Seal this letter?') }}
                    </h2>
                    <p class="mt-3 text-sm" style="color: var(--ink-soft);">
                        {{ __('Sending is final. Once a letter is sealed there is no way to unsend, unseal, or edit it — not even before delivery.') }}
                    </p>
                    <div class="mt-6 flex justify-end gap-3">
                        <button type="button" class="pp-btn pp-btn-ghost" :disabled="submitting"
                            @click="$dispatch('close-modal', 'confirm-send')">
                            {{ __('Keep editing') }}
                        </button>
                        <button type="button" class="pp-btn pp-btn-solid" :disabled="submitting"
                            @click="document.getElementById('intent-field').value = 'send'; document.getElementById('letter-form').requestSubmit();">
                            <span x-show="!submitting" x-cloak>{{ __('Yes, seal & send') }}</span>
                            <span x-show="submitting" x-cloak class="inline-flex items-center gap-2">
                                <span class="pp-spinner"></span>
                                {{ __('Sealing…') }}
                            </span>
                        </button>
                    </div>
                </div>
            </x-modal>

            @if ($letter->exists && $letter->is_draft)
                <div class="mt-4 flex justify-end">
                    <x-download-links :message="$letter" />
                </div>
                <form method="POST" action="{{ route('messages.destroy', $letter) }}" class="mt-4 text-right"
                    @submit="if (!confirm(@js(__('Delete this draft for good?')))) { $event.preventDefault(); return; } submitting = true">
                    @csrf
                    @method('DELETE')
                    <button type="submit"
                        class="text-sm pp-destructive pp-mono underline">
                        {{ __('Delete this draft') }}
                    </button>
                </form>
            @endif
        </div>
    </div>
</x-app-layout>