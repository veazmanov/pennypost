<x-app-layout>
    <x-slot name="header">
        <div class="flex items-center justify-between">
            <h2 class="pp-serif text-xl font-semibold">Journal</h2>
            <div class="flex items-center gap-3">
                <a class="pp-link" href="{{ route('journal.days') }}">Days</a>
                <a class="pp-btn pp-btn-ghost" href="{{ route('journal.index') }}">Today</a>
            </div>
        </div>
    </x-slot>
    <div class="pp-content-wrap py-6 space-y-6">
        @php
            $month = $day->startOfMonth();
            $date = $day->toDateString();
        @endphp
        <div class="flex items-center justify-between gap-3">
            <a class="pp-link pp-day-step" aria-label="Previous day" href="?day={{ $day->subDay()->toDateString() }}">←</a>
            <h1 class="pp-serif text-2xl text-center">{{ $day->format('l, j F Y') }}</h1>
            @if ($day->isToday())
                <span class="pp-day-step" aria-hidden="true" style="opacity:.25">→</span>
            @else
                <a class="pp-link pp-day-step" aria-label="Next day" href="?day={{ $day->addDay()->toDateString() }}">→</a>
            @endif
        </div>
        <div x-data="{ editingTitle: false }" class="text-center">
            <button type="button" class="max-w-full" x-show="!editingTitle"
                @click="editingTitle = true; $nextTick(() => $refs.title.focus())">
                @if ($title !== null)
                    <span class="pp-serif text-2xl break-words" style="color:var(--ink)">{{ $title }}</span>
                    <span class="block pp-link text-sm mt-1">Edit day title</span>
                @else
                    <span class="pp-link">Add a title for this day</span>
                @endif
            </button>
            <form x-cloak x-show="editingTitle" method="post" action="{{ route('journal.title') }}" class="space-y-3">
                @csrf @method('PUT')
                <input type="hidden" name="day" value="{{ $date }}">
                <input x-ref="title" type="text" name="title" value="{{ $title }}" maxlength="120"
                    aria-label="Day title" class="pp-input w-full" placeholder="Give this day a title">
                <button class="pp-btn pp-btn-solid">Save title</button>
                <button type="button" class="pp-link" @click="editingTitle = false; $el.form.reset()">Cancel</button>
                @if ($title !== null)
                    <button class="pp-link" @click="$refs.title.value = ''">Remove title</button>
                @endif
            </form>
        </div>
        <details class="pp-paper-card pp-journal-paper p-4" @if(request('calendar')) open @endif>
            <summary class="pp-mono text-xs cursor-pointer">Calendar · {{ $month->format('F Y') }}</summary>
            <div class="flex justify-between items-center my-4">
                <a class="pp-link" href="?calendar=1&day={{ $month->subMonth()->toDateString() }}">← {{ $month->subMonth()->format('M') }}</a>
                <form method="get">
                    <input type="date" aria-label="Jump to date" name="day" value="{{ $date }}" max="{{ today()->toDateString() }}" required>
                    <button class="pp-link">Go</button>
                </form>
                @if (!$month->isCurrentMonth())
                    <a class="pp-link" href="?calendar=1&day={{ $month->addMonth()->toDateString() }}">{{ $month->addMonth()->format('M') }} →</a>
                @endif
            </div>
            <div class="grid grid-cols-7 text-center pp-mono text-xs">
                @foreach (['Mo','Tu','We','Th','Fr','Sa','Su'] as $label)
                    <span class="py-2">{{ $label }}</span>
                @endforeach
                @for ($i = 1; $i <= $month->daysInMonth; $i++)
                    @php($cell = $month->setDay($i))
                    @if ($cell->isAfter(today()))
                        <span class="py-2 opacity-40">{{ $i }}</span>
                    @else
                        <a href="?day={{ $cell->toDateString() }}" class="py-2 hover:underline"
                            style="grid-column:{{ $cell->dayOfWeekIso }}; {{ $i === $day->day ? 'background:var(--ink);color:var(--paper-card)' : '' }}">
                            {{ $i }}{{ $days->contains($cell->toDateString()) ? '•' : '' }}
                        </a>
                    @endif
                @endfor
            </div>
            <p class="pp-mono text-xs mt-3">• Days with notes or a title</p>
        </details>

        <p class="text-sm" style="color:var(--ink-soft)">Only you can see your notes and reminders.</p>
        <x-input-error :messages="$errors->all()" />
        @foreach ($entries as $entry)
            <article class="pp-paper-card pp-journal-paper p-6 space-y-4" x-data="journalNote(@js(route('users.search')), {{ auth()->id() }})">
                <div x-show="!editing">
                    <div class="pp-serif whitespace-pre-wrap break-words text-xl leading-relaxed" x-ref="note" @mouseup="selectText()" @touchend="selectText()" @keyup="selectText()">{{ $entry->body }}</div>
                    @foreach ($entry->enclosures ?? [] as $url)
                        <a class="pp-link block break-all" href="{{ $url }}" rel="noreferrer">{{ $url }}</a>
                    @endforeach
                    <div class="flex gap-4 mt-4 text-sm">
                        <button class="pp-link" @click="startMark()">Something to tell…</button>
                        <button class="pp-link" @click="editing = true">Edit</button>
                    </div>
                </div>
                <form x-cloak x-show="marking && !editing" method="post" action="{{ route('journal.mark', $entry) }}" class="space-y-3">
                    @csrf
                    <label class="block text-sm">Private reminder · select a passage above or trim its ends here
                        <textarea class="w-full pp-serif" rows="3" name="passage" required x-model="passage"></textarea>
                    </label>
                    <input placeholder="Find a friend" aria-label="Find a friend" x-model="name" @input="friend = null" @input.debounce.250ms="search()" autocomplete="off">
                    <input type="hidden" name="friend_id" :value="friend">
                    <template x-for="person in people" :key="person.id">
                        <button type="button" class="block pp-link" @click="friend = person.id; name = person.name; people = []" x-text="person.name"></button>
                    </template>
                    <button class="pp-btn pp-btn-ghost" :disabled="!friend">Mark passage</button>
                    <button type="button" class="pp-link" @click="marking = false">Cancel</button>
                    <p role="alert" x-text="error"></p>
                </form>
                @foreach ($entry->marks as $mark)
                    @if ($mark->friend)
                        <form class="text-sm border-t pt-3" method="post" action="{{ route('journal.unmark', [$entry, $mark]) }}">
                            @csrf @method('DELETE')
                            <a class="pp-link" href="{{ route('messages.create', ['to_id'=>$mark->friend_id,'to_name'=>$mark->friend->name]) }}">Write to {{ $mark->friend->name }} →</a>
                            <span class="break-words">“{{ Str::limit($mark->body, 90) }}”</span>
                            <button class="pp-link">Unmark</button>
                        </form>
                    @endif
                @endforeach
                <div x-cloak x-show="editing">
                    @include('journal-editor', ['note' => $entry])
                    <form method="post" action="{{ route('journal.destroy', $entry) }}" onsubmit="return confirm('Delete this note and its reminders permanently?')">
                        @csrf @method('DELETE')
                        <button class="pp-link pp-destructive text-sm mt-4">Delete note</button>
                    </form>
                </div>
            </article>
        @endforeach
        <section class="pp-paper-card pp-journal-paper p-6">
            @include('journal-editor', ['note' => null])
        </section>
    </div>
</x-app-layout>
