<x-app-layout>
    <x-slot name="header">
        <div class="flex items-center justify-between gap-4 flex-wrap">
            <h2 class="pp-serif font-semibold text-xl pp-ink">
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
                <div class="pp-paper-card p-6 text-sm space-y-3 pp-muted">
                    <p>{{ __("Your correspondence will appear here.") }}</p>
                    <a class="pp-link inline-block" href="{{ route('directory.index') }}">Find someone in the directory</a>
                </div>
            @else
                {{-- One sheet with a plain list of names. The dividers run edge to edge in the
                     page colour, so each name reads as its own strip of paper. --}}
                <ul class="pp-paper-card pp-letter-bleed divide-y divide-[var(--page-bg)]">
                    @foreach ($correspondences as $thread)
                        <li>
                            <a href="{{ route('correspondence.show', $thread) }}"
                                class="pp-thread-link flex items-baseline justify-between gap-4 px-4 py-4 sm:px-8">
                                <span class="pp-serif font-medium uppercase min-w-0 break-words pp-ink">
                                    {{ $thread->name }}
                                </span>
                                <span class="pp-mono text-xs shrink-0 pp-muted">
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

            <div class="mt-8 flex items-baseline justify-between gap-4">
                <h3 class="pp-serif font-semibold text-xl pp-ink">{{ __('Circulars') }}</h3>
                <a href="{{ route('circulars.create') }}" class="pp-link text-sm">{{ __('New circular') }}</a>
            </div>
            @if ($circulars->isNotEmpty())
                <ul class="mt-4 pp-paper-card pp-letter-bleed divide-y divide-[var(--page-bg)]">
                    @foreach ($circulars as $circular)
                        <li>
                            <a href="{{ route('circulars.show', $circular) }}"
                                class="pp-thread-link flex items-baseline justify-between gap-4 px-4 py-4 sm:px-8">
                                <span class="pp-serif font-medium uppercase min-w-0 break-words pp-ink">{{ $circular->name }}</span>
                                <span @class(['pp-mono text-xs shrink-0 pp-muted', 'font-bold' => $circular->hasUnread])>
                                    @if ($circular->draftCount)
                                        {{ trans_choice('Draft|:count drafts', $circular->draftCount, ['count' => $circular->draftCount]) }} ·
                                    @endif
                                    {{ trans_choice(':count letter|:count letters', $circular->letterCount, ['count' => $circular->letterCount]) }}{{ $circular->hasUnread ? ' · '.__('Unread') : '' }}
                                </span>
                            </a>
                        </li>
                    @endforeach
                </ul>
            @endif
        </div>
    </div>
</x-app-layout>