<x-app-layout>
    <x-slot name="header">
        <h2 class="pp-serif font-semibold text-xl pp-ink">
            {{ __('Directory') }}
        </h2>
    </x-slot>

    <div class="py-12">
        <div class="pp-content-wrap space-y-4">
            <div class="flex items-center justify-between gap-4 flex-wrap">
                <form method="GET" action="{{ route('directory.index') }}" class="flex-1" style="min-width: 220px;">
                    <x-text-input type="text" name="q" aria-label="Search by name" value="{{ $query }}" placeholder="{{ __('Search by name…') }}"
                        class="w-full" />
                </form>
                <p class="pp-mono text-xs whitespace-nowrap pp-muted">
                    {{ trans_choice(':count member|:count members', $totalMembers, ['count' => $totalMembers]) }}
                </p>
            </div>

            @forelse ($people as $person)
                <a href="{{ route('correspondence.show', $person) }}"
                    class="pp-paper-card p-4 sm:p-6 flex items-center justify-between gap-4 flex-wrap"
                    style="text-decoration: none;">
                    <div>
                        <p class="pp-serif font-medium uppercase pp-ink">{{ $person->name }}</p>
                        <p class="pp-mono text-xs mt-1 pp-muted">
                            @if ($person->username)
                                <span class="break-all">{{ '@'.$person->username }}</span> ·
                            @endif
                            {{ __('Joined') }} {{ $person->created_at->format('M Y') }}
                        </p>
                    </div>
                </a>
            @empty
                <div class="pp-paper-card p-6 text-sm pp-muted">
                    {{ __('No one matches that search.') }}
                </div>
            @endforelse

            {{ $people->links() }}
        </div>
    </div>
</x-app-layout>
