<x-info-page title="About Penny Post">
    <p class="pp-lede">Penny Post is a place to write letters online. We missed the pleasure of sitting down to write to a friend, and the particular anticipation of waiting for a letter in return.</p>
    <p class="pp-lede">A letter gives you room to think. You can start one over breakfast, leave it for a few days and come back when you know how to end it.</p>
    <p class="pp-lede">Once you seal it, the post takes its time. There are no typing indicators or read receipts. Your friend can read it twice, take a walk and reply when they’re ready.</p>
    <a class="pp-link" href="{{ route('schedule') }}">When does the post arrive?</a>
    <p class="pp-mono text-sm mt-7 flex flex-wrap gap-x-5 gap-y-2 pp-muted">
        <span>{{ trans_choice(':count letter delivered|:count letters delivered', $deliveredCount, ['count' => number_format($deliveredCount)]) }}</span>
        <span>{{ trans_choice(':count in the post|:count in the post', $inTransitCount, ['count' => number_format($inTransitCount)]) }}</span>
        <span>{{ trans_choice(':count member|:count members', $memberCount, ['count' => number_format($memberCount)]) }}</span>
    </p>

    @if ($buildStats)
        <x-site-stats :stats="$buildStats" />
    @endif
</x-info-page>
