<x-app-layout>
    <x-slot name="header">
        <div class="flex items-center justify-between">
            <h2 class="pp-serif text-xl font-semibold">Journal days</h2>
            <a class="pp-btn pp-btn-ghost" href="{{ route('journal.index') }}">Today</a>
        </div>
    </x-slot>
    <div class="pp-content-wrap py-6 space-y-4">
        <ul class="pp-paper-card pp-journal-paper divide-y divide-[var(--letter-paper-edge)]">
            @forelse ($days as $item)
                <li>
                    <a class="block p-4 sm:px-8 hover:underline" href="{{ route('journal.index', ['day' => $item->day]) }}">
                        <time class="pp-mono text-xs" datetime="{{ $item->day }}">{{ \Carbon\CarbonImmutable::parse($item->day)->format('l, j F Y') }}</time>
                        <span class="block pp-serif text-xl break-words">{{ $item->title ?? 'Untitled' }}</span>
                    </a>
                </li>
            @empty
                <li class="p-6">Your days will appear here when you write a note or add a title.</li>
            @endforelse
        </ul>
        <div class="flex justify-between">
            @if ($days->previousPageUrl())
                <a class="pp-link" href="{{ $days->previousPageUrl() }}">← Newer days</a>
            @endif
            @if ($days->nextPageUrl())
                <a class="pp-link" href="{{ $days->nextPageUrl() }}">Older days →</a>
            @endif
        </div>
    </div>
</x-app-layout>
