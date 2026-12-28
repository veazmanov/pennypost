<x-info-page title="Delivery schedule">
    <p class="pp-lede">{{ \App\Models\Message::scheduleDescription() }}</p>
    <h2 class="pp-h2 pp-serif">The daily cut-off</h2>
    <p class="pp-lede mt-3">Seal a letter at or before {{ config('pennypost.delivery_time') }} UTC and it arrives tomorrow. After that instant, it arrives the day after tomorrow. Weekends count too.</p>
    @php
        $cutoff = \Carbon\CarbonImmutable::parse('Monday '.config('pennypost.delivery_time'), 'UTC');
    @endphp
    <table class="w-full text-left pp-paper-card" style="caption-side: top;">
        <caption class="text-left pb-3" style="color: #d6d6d6">An example in UTC</caption>
        <thead>
            <tr><th scope="col" class="p-3">Sealed</th><th scope="col" class="p-3">Delivered</th></tr>
        </thead>
        <tbody>
            @foreach ([$cutoff->subMinute(), $cutoff, $cutoff->addMinute()] as $sealed)
                <tr class="border-t border-[var(--line)]">
                    <td class="p-3">{{ $sealed->format('l H:i') }}</td>
                    <td class="p-3">{{ \App\Models\Message::nextBatchFor($sealed)->format('l H:i') }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>
    <p class="pp-lede mt-7">The clock starts when you seal your letter. While you write, you’ll see the expected delivery time in your own time zone. You can leave a draft as long as you like.</p>
</x-info-page>
