@props(['nextBatch'])
<dialog x-ref="confirmSend" aria-labelledby="seal-title" class="m-auto w-[calc(100%-2rem)] max-w-md bg-transparent p-0 backdrop:bg-black/60">
    <div class="pp-letter-card p-6 sm:p-8">
        <h2 id="seal-title" class="pp-serif text-lg font-medium pp-ink">
            {{ __('Seal this letter?') }}
        </h2>
        <p class="my-3 break-words" style="color: var(--ink)">To <strong x-text="query"></strong>
            <span x-text="recipientDetail()"></span>
        </p>
        <p x-show="circularId" class="mb-3 text-sm pp-ink">
            {{ __('Every member will get this letter, and anyone added later can read it too.') }}
        </p>
        <x-delivery-preview :next-batch="$nextBatch" />
        <p class="mt-3 text-sm pp-muted">
            {{ __('Sending is final. Once a letter is sealed there is no way to unsend, unseal, or edit it — not even before delivery.') }}
        </p>
        <div class="mt-6 flex flex-wrap justify-end gap-3">
            <button type="button" class="pp-btn pp-btn-ghost" :disabled="submitting"
                autofocus @click="$refs.confirmSend.close()">
                {{ __('Keep editing') }}
            </button>
            <button type="button" class="pp-btn pp-btn-solid" :disabled="submitting"
                @click="submitLetter('send')">
                <span x-show="!submitting" x-cloak>{{ __('Yes, seal & send') }}</span>
                <span x-show="submitting" x-cloak class="inline-flex items-center gap-2">
                    <span class="pp-spinner"></span>
                    {{ __('Sealing…') }}
                </span>
            </button>
        </div>
    </div>
</dialog>
