<x-app-layout>
    <x-slot name="header">
        <div class="flex items-center justify-between gap-4 flex-wrap">
            <h2 class="pp-serif font-semibold text-xl pp-ink break-words min-w-0">{{ $circular->name }}</h2>
            <a href="{{ route('messages.create', ['circular' => $circular->id]) }}" class="pp-btn pp-btn-solid">
                {{ __('Write') }}
                <x-icons.pen />
            </a>
        </div>
    </x-slot>

    <div class="py-6 sm:py-12">
        <div class="pp-content-wrap space-y-6">
            <x-sealed-notice />

            <details class="pp-paper-card p-4 sm:p-6" @if ($members->count() === 1 || $errors->any()) open @endif>
                <summary class="pp-mono text-xs cursor-pointer">
                    {{ trans_choice(':count member|:count members', $members->count(), ['count' => $members->count()]) }}
                </summary>
                <ul class="mt-4 space-y-2">
                    @foreach ($members as $member)
                        <li class="pp-serif break-words">
                            {{ $member->name }}
                            @if ($member->username)
                                <span class="text-sm pp-muted">{{ '@'.$member->username }}</span>
                            @endif
                        </li>
                    @endforeach
                </ul>
                <form method="POST" action="{{ route('circulars.members.store', $circular) }}" class="mt-4 space-y-3">
                    @csrf
                    <label for="member" class="pp-field-label">{{ __('Add someone') }}</label>
                    <input id="member" name="member" type="text" class="pp-input w-full" value="{{ old('member') }}"
                        placeholder="{{ __('Full name or @username') }}" autocomplete="off" required>
                    <x-input-error :messages="$errors->get('member')" />
                    <p class="text-sm pp-muted">{{ __('New members can read every letter already delivered to this circular.') }}</p>
                    <button class="pp-btn pp-btn-solid">{{ __('Add') }}</button>
                </form>
                <form method="POST" action="{{ route('circulars.leave', $circular) }}" class="mt-4 text-right"
                    onsubmit="return confirm(@js(__('Leave this circular? You will no longer see its letters.')))">
                    @csrf
                    @method('DELETE')
                    <button class="text-sm pp-destructive pp-mono underline">{{ __('Leave this circular') }}</button>
                </form>
            </details>

            @foreach ($drafts as $draft)
                <x-draft-card :draft="$draft" />
            @endforeach

            @if ($letters->isNotEmpty() || $drafts->isEmpty())
            <div class="pp-letter-plain pp-letter-bleed">
                @forelse ($letters as $letter)
                    <div id="letter-{{ $letter->id }}" class="pp-letter-entry px-4 py-8 sm:p-12">
                        <div class="flex items-baseline justify-end gap-4">
                            @unless ($letter->isDelivered())
                                <x-in-the-post :letter="$letter" />
                            @endunless
                            <p @class(['pp-serif pp-muted', 'font-bold' => $letter->sender_id !== auth()->id() && $letter->delivered_at?->gt($lastReadAt)])>
                                {{ $letter->sent_at->format('j F Y') }}
                            </p>
                        </div>

                        <p class="pp-serif mt-6 text-center pp-letter-text">
                            <span class="italic">{{ __('To') }}</span>
                            <span class="uppercase" style="margin-left: 0.75rem;">{{ $circular->name }}</span>
                        </p>

                        <p class="mt-8 whitespace-pre-wrap pp-serif pp-letter-text">{{ \App\Support\LetterText::html($letter->body) }}</p>

                        <p class="mt-8 text-right pp-serif pp-letter-text">[{{ $letter->sender->name }}]</p>

                        @foreach ($letter->enclosures ?? [] as $url)
                            <div class="pp-enclosure">
                                <a href="{{ $url }}" target="_blank" rel="noopener" class="pp-link pp-mono break-all">{{ $url }}</a>
                            </div>
                        @endforeach

                        @if ($letter->isDelivered())
                            <div class="mt-6 flex justify-end">
                                <x-download-links :message="$letter" />
                            </div>
                        @endif
                    </div>
                @empty
                    <div class="px-4 py-8 sm:p-12 text-sm pp-muted">{{ __('Nothing here yet.') }}</div>
                @endforelse
            </div>
            @endif

            @if ($letters->hasPages())
                <nav aria-label="Letter history" class="flex flex-wrap gap-4 mt-6">
                    @if ($letters->previousPageUrl())
                        <a class="pp-link" href="{{ $letters->previousPageUrl() }}">← Newer letters</a>
                    @endif
                    @if ($letters->nextPageUrl())
                        <a class="pp-link ml-auto" href="{{ $letters->nextPageUrl() }}">Older letters →</a>
                    @endif
                </nav>
            @endif
        </div>
    </div>
</x-app-layout>
