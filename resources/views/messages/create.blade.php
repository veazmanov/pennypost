<x-app-layout script="resources/js/write.js">
    <x-slot name="header">
        {{-- With no back link there's nothing left in here on phones, so the header hides itself there. --}}
        <div @class(['pp-compose-header', 'pp-compose-header--bare' => ! $backUrl])
            style="display: grid; grid-template-columns: 1fr auto; align-items: center; gap: 16px;">
            <div>
                @if ($backUrl)
                    <a href="{{ $backUrl }}" class="pp-mono text-xs block pp-quiet-link">
                        ← {{ __('Back') }}
                    </a>
                @endif
            </div>

            {{-- On phones these move to the sticky bar at the foot of the letter. --}}
            <div class="hidden sm:flex items-center gap-3" x-data="{ submitting: false, toSelf: false, italic: false }" @italic-state.window="italic = $event.detail" @journal-mode.window="toSelf = $event.detail"
                x-on:letter-submitting.window="submitting = true">
                <button type="button" @click="$dispatch('toggle-fullscreen')" class="pp-btn pp-btn-ghost"
                    :disabled="submitting">
                    {{ __('Full screen') }}
                </button>
                <x-compose.actions header />
            </div>
        </div>
    </x-slot>

    <div class="py-6 sm:py-12">
        @php
            $journalEnabled = auth()->user()->can('journal');
            $compose = [
                'letter' => [
                    'blockedSelfId' => $journalEnabled ? null : auth()->id(),
                    'authorId' => $journalEnabled ? auth()->id() : null,
                    'id' => $letter->id,
                    'body' => old('body', $letter->body ?? ''),
                    'recipientId' => old('recipient_id', $letter->recipient_id ?? $person?->id ?? ''),
                    'circularId' => old('circular_id', $circular?->id ?? ''),
                    'username' => $person?->username,
                    'recipientName' => old('recipient_name', $circular?->name ?? $person?->name ?? ''),
                    'enclosures' => old('enclosures', $letter->enclosures ?? []),
                    'updatedAt' => $letter->updated_at?->getTimestampMs(),
                ],
                'maxLength' => config('pennypost.max_letter_length'),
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
                    'recipientNotFound' => __("We couldn't find that person or circular — pick them from the suggestions before sending."),
                    'recipientMissing' => __('Who is this letter to? Type their name and pick them from the suggestions.'),
                    'bodyEmpty' => __('Your letter is empty — write something before sealing it.'),
                    'bodyTooLong' => \App\Support\LetterRules::messages()['body.max'],
                ],
            ];
        @endphp
        <div class="pp-content-wrap" x-data="compose(@js($compose))"
            x-on:toggle-fullscreen.window="fullscreen = !fullscreen"
            x-on:toggle-italic.window="toggleItalic()"
            x-on:save-draft.window="submitLetter('draft')"
            x-on:request-send.window="requestSend()"
            x-on:keydown.escape.window="if (fullscreen && !$refs.confirmSend.open) fullscreen = false">

            <div x-show="fullscreen" x-cloak class="mb-6">
                <button type="button" @click="fullscreen = false" class="pp-mono text-xs pp-text-action">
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
                <div class="pp-stamp-badge text-sm mb-4">{{ __('Draft saved.') }}</div>
            @endif

            <div class="pp-letter-plain pp-letter-bleed px-4 py-6 sm:p-12" :class="{ 'pp-editor-fullscreen': fullscreen }">
                <form id="letter-form" method="POST" x-ref="form"
                    action="{{ $letter->exists ? route('messages.update', $letter) : route('messages.store') }}"
                    :action="formAction" @submit="onSubmit($event)">
                    @csrf
                    <input type="hidden" name="intent" x-ref="intent" value="draft">
                    {{-- Bound rather than @method, because an autosave can turn a new letter into a draft. --}}
                    <input type="hidden" name="_method" value="PUT" :disabled="!draftId" @disabled(! $letter->exists)>

                    <div class="text-right">
                        <p class="pp-serif pp-muted">
                            {{ now()->format('j F Y') }}
                        </p>
                    </div>

                    <x-compose.recipient :left-circular="$leftCircular" />

                    <div class="mt-8">
                        <span id="body-label" class="sr-only">{{ __('Your letter') }}</span>
                        <div x-ref="body" role="textbox" aria-multiline="true" aria-labelledby="body-label"
                            data-placeholder="Start your letter here…" aria-placeholder="Start your letter here…"
                            class="pp-letter-editor pp-serif mt-3 text-[1.25rem] leading-[1.75]"></div>
                        <input type="hidden" name="body" :value="body">
                        <p x-show="bodyProblem" x-cloak x-text="bodyProblem" role="alert"
                            class="mt-2 text-sm text-[var(--error-red)]"></p>
                        @error('body')
                            <p class="mt-2 text-sm text-[var(--error-red)]">{{ $message }}</p>
                        @enderror
                    </div>

                    <div class="mt-8 text-right">
                        <p class="pp-serif pp-letter-text">
                            [{{ auth()->user()->name }}]
                        </p>
                    </div>
                </form>
            </div>

            <div class="pp-compose-meta">
                @can('journal')
                <p x-show="toSelf" x-cloak class="pp-mono text-xs">Saving adds this text to today’s private journal page.</p>
                @endcan
                <div x-show="!toSelf">
                    <p class="pp-mono text-xs" style="color: var(--ink-soft); margin: 0;">
                        {{ __('Sending is final — letters can\'t be unsent or edited once sealed.') }}
                    </p>
                    {{-- Formatted in the browser so it shows in the writer's own time zone. --}}
                    <x-delivery-preview :next-batch="$nextBatch" />
                </div>
                <p class="pp-mono text-xs" style="margin: 0;" role="status" x-text="saveStatus()"
                    :style="{ color: saveState === 'failed' ? 'var(--error-red)' : 'var(--ink-soft)' }"></p>
            </div>

            <x-compose.enclosures />

            <div x-show="fullscreen" x-cloak class="hidden sm:flex justify-end gap-3 mt-6 pt-6"
                style="border-top: 1px solid var(--line);">

                <x-compose.actions />
            </div>

            {{-- Phones only: stays at the bottom of the screen while the letter scrolls under it. --}}
            <div class="pp-compose-actions sm:hidden">
                <x-compose.actions mobile />
            </div>
            <x-compose.confirmation :next-batch="$nextBatch" />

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
