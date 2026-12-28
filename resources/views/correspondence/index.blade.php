<x-app-layout>
    <x-slot name="header">
        <div class="flex items-center justify-between gap-4 flex-wrap">
            <h2 class="pp-serif font-semibold text-xl" style="color: var(--ink);">
                {{ __('My correspondence') }}
            </h2>
            <div class="flex items-center gap-3">
                @if ($draftCount > 0)
                    <a href="{{ route('messages.drafts') }}" class="pp-btn pp-btn-ghost">
                        {{ __('Drafts') }} · {{ $draftCount }}
                    </a>
                @endif
                <a href="{{ route('messages.create') }}" class="pp-btn pp-btn-solid">
                    {{ __('Write') }}
                    <x-icons.pen />
                </a>
            </div>
        </div>
    </x-slot>

    <div class="py-6 sm:py-12">
        <div class="pp-content-wrap">
            @if ($correspondences->isEmpty())
                <div class="pp-paper-card p-6 text-sm space-y-3" style="color: var(--ink-soft);">
                    <p>{{ __("Your correspondence will appear here.") }}</p>
                    <a class="pp-link inline-block" href="{{ route('directory.index') }}">Find someone in the directory</a>
                </div>
            @else
                {{-- One sheet with a plain list of names. The dividers run edge to edge in the
                     page colour, so each name reads as its own strip of paper. --}}
                <ul class="pp-paper-card pp-letter-bleed divide-y divide-[var(--page-bg)]">
                    @foreach ($correspondences as $thread)
                        <li>
                            <a href="{{ route('correspondence.show', $thread->person) }}"
                                class="pp-thread-link flex items-baseline justify-between gap-4 px-4 py-4 sm:px-8">
                                <span class="pp-serif font-medium uppercase min-w-0 break-words" style="color: var(--ink);">
                                    {{ $thread->person->name }}
                                </span>
                                <span class="pp-mono text-xs shrink-0" style="color: var(--ink-soft);">
                                    @if ($thread->draftCount)
                                        {{ trans_choice('Draft|:count drafts', $thread->draftCount, ['count' => $thread->draftCount]) }}
                                    @endif
                                    @if ($thread->draftCount && $thread->letterCount)
                                        <span aria-hidden="true"> · </span>
                                    @endif
                                    @if ($thread->letterCount)
                                        <span @class(['font-bold' => $thread->hasUnread])
                                            title="{{ trans_choice(':count letter|:count letters', $thread->letterCount, ['count' => $thread->letterCount]) }}">
                                            <span aria-hidden="true">({{ $thread->letterCount }}){{ $thread->hasUnread ? ' Unread' : '' }}</span>
                                            <span class="sr-only">
                                                {{ trans_choice(':count letter|:count letters', $thread->letterCount, ['count' => $thread->letterCount]) }}
                                                {{ $thread->hasUnread ? __('Unread letters') : '' }}
                                            </span>
                                        </span>
                                    @endif
                                </span>
                            </a>
                        </li>
                    @endforeach
                </ul>
            @endif
        </div>
    </div>
</x-app-layout>