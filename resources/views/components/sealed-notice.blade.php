@if (session('status') === 'message-sent')
    <div class="pp-stamp-badge text-sm mb-4">
        {{ __('Sealed! Your letter will arrive on :day the :date.', [
            'day' => session('deliveryDayName'),
            'date' => session('deliveryDayOrdinal'),
        ]) }}
    </div>
@endif
