<x-app-layout script="resources/js/journal-page.js">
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

        <x-input-error :messages="$errors->all()" />
        <article class="pp-paper-card pp-journal-paper p-6 sm:p-8"
            x-data="journalNote(@js(route('journal.store')), @js($entry ? route('journal.update', $entry) : null), @js($entry?->journalVersion()), @js($date), @js($entry?->body ?? ''))"
            @click.window="followLink($event)"
            @beforeunload.window="warnIfUnsaved($event)" @visibilitychange.document="if (document.hidden) save()">
            <noscript>Enable JavaScript to save journal entries.</noscript>
            <span id="journal-label" class="sr-only">Journal note</span>
            <div x-ref="body" role="textbox" aria-multiline="true" aria-labelledby="journal-label" @blur="save()"
                data-placeholder="What’s on your mind?" aria-placeholder="What’s on your mind?"
                class="pp-letter-editor pp-serif text-xl leading-relaxed"
                style="min-height:16rem">{{ \App\Support\LetterText::html($entry?->body) }}</div>
            @foreach ($entry->enclosures ?? [] as $url)
                <a class="pp-link block break-all" href="{{ $url }}" rel="noreferrer">{{ $url }}</a>
            @endforeach
            <div class="mt-4 flex flex-wrap items-center justify-between gap-3">
                <p class="pp-mono text-xs" role="status" x-text="status" :style="{color: failed ? 'var(--error-red)' : 'var(--ink-soft)'}"></p>
                <x-italic-button @click="toggleItalic()" />
                <button class="pp-link" x-cloak x-show="failed" @click="save()">Retry save</button>
                <form method="post" x-cloak x-show="url" :action="url" @submit="confirmDelete($event)">
                    @csrf @method('DELETE')
                    <input type="hidden" name="version" :value="version">
                    <button class="pp-link pp-destructive text-sm" :disabled="saving">Delete note</button>
                </form>
            </div>
        </article>
    </div>
</x-app-layout>
