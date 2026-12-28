@props(['nextBatch'])
<p class="pp-mono text-xs" style="color: var(--ink-soft); margin: 0;"
    x-data="deliveryPreview(@js($nextBatch->toIso8601String()), @js(config('pennypost.delivery_days')))"
    @focus.window="refresh()">
    {{ __('Seal now and it arrives') }}
    <span x-text="arrivesAt.toLocaleString(undefined, {
        weekday: 'long', day: 'numeric', month: 'long', hour: '2-digit', minute: '2-digit', timeZoneName: 'short',
    })">{{ $nextBatch->utc()->format('l j F, H:i') }} UTC</span>
</p>
