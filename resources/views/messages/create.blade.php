<x-app-layout script="resources/js/write.js">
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
                'justSaved' => session('status') === 'draft-saved',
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
        <div class="pp-content-wrap" x-data="compose(@js($compose))">

            @if ($backUrl)
                <a href="{{ $backUrl }}" class="pp-mono text-xs pp-quiet-link block w-fit mb-4">
                    ← {{ __('Back') }}
                </a>
            @endif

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

            <div class="relative">
            <div class="pp-compose-side pp-compose-side--left"><div><x-compose.tools /><x-compose.status class="w-0 min-w-full" /></div></div>
            <div class="pp-letter-plain pp-letter-bleed px-4 py-6 sm:p-12">
                <form id="letter-form" method="POST" x-ref="form"
                    action="{{ $letter->exists ? route('messages.update', $letter) : route('messages.store') }}"
                    :action="formAction" @submit="onSubmit($event)">
                    @csrf
                    <input type="hidden" name="intent" x-ref="intent" value="draft">
                    {{-- Bound rather than @method, because an autosave can turn a new letter into a draft. --}}
                    <input type="hidden" name="_method" value="PUT" :disabled="!draftId" @disabled(! $letter->exists)>

                    <div class="flex items-baseline justify-between gap-4 px-0.5">
                        {{-- Names aren't unique, so this says which person was picked, or that it's a circular. --}}
                        <p class="pp-serif break-all" x-show="hasRecipient()" x-cloak><span class="opacity-40" x-text="circularId ? '' : username ? '@' : '#'"></span><span x-text="circularId ? '(circular)' : username || recipientId"></span></p>
                        <p class="pp-serif pp-muted ml-auto shrink-0">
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
            <div class="pp-compose-side pp-compose-side--right"><div><x-compose.send /></div></div>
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
            </div>

            <x-compose.enclosures />

            {{-- Where there's no room beside the letter, the tools stay at the bottom of the screen. --}}
            <div class="pp-compose-bar">
                <x-compose.status class="basis-full min-h-4" />
                <x-compose.tools />
                <x-compose.send class="flex-1" />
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
