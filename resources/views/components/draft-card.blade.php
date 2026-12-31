@props(['draft'])

<a href="{{ route('messages.edit', $draft) }}" class="pp-paper-card block p-4 sm:p-6 mb-4">
    <p class="pp-mono text-xs pp-muted">
        {{ __('Draft') }} · {{ $draft->updated_at->diffForHumans() }}
    </p>
    <p class="pp-serif text-xl break-words line-clamp-3 my-2">{{ $draft->body !== '' ? \App\Support\LetterText::html($draft->body) : __('Empty draft') }}</p>
    <span class="pp-link text-sm">{{ __('Continue writing') }} →</span>
</a>
