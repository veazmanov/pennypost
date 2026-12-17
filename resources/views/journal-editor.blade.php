<form method="post" action="{{ $note ? route('journal.update', $note) : route('journal.store') }}">
    @csrf
    @if ($note)
        @method('PUT')
        @if ($note->marks->isNotEmpty())
            <p class="text-sm">Changing a marked passage removes its reminder.</p>
        @endif
    @endif
    <label class="pp-mono text-xs">{{ $note ? 'Edit note' : 'New note' }}
        <input type="date" name="day" value="{{ $date }}" max="{{ today()->toDateString() }}" required>
    </label>
    <textarea name="body" aria-label="Journal note" class="pp-textarea-plain pp-serif text-xl leading-relaxed my-4"
        style="min-height:10rem;resize:vertical;overflow:auto;field-sizing:content" maxlength="20000" required
        placeholder="What’s on your mind?">{{ $note?->body }}</textarea>
    <button class="pp-btn pp-btn-solid">{{ $note ? 'Save changes' : 'Save note' }}</button>
    @if ($note)
        <button type="button" class="pp-link" @click="editing = false">Cancel</button>
    @endif
</form>
