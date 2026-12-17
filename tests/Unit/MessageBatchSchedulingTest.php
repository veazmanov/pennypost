<?php

use App\Models\Message;
use Carbon\CarbonImmutable;

test('the first noon UTC at least 24 hours after sealing is used', function ($sent, $expected) {
    $time = CarbonImmutable::parse($sent, 'UTC');
    $batch = Message::nextBatchFor($time);
    expect($batch->toDateTimeString())->toBe($expected)
        ->and($time->diffInHours($batch))->toBeGreaterThanOrEqual(24)
        ->and($time->diffInHours($batch))->toBeLessThan(48)
        ->and(Message::cutoffFor($batch)->greaterThanOrEqualTo($time))->toBeTrue();
})->with([
    ['2026-08-10 09:00:00', '2026-08-11 12:00:00'],
    ['2026-08-10 12:00:00', '2026-08-11 12:00:00'],
    ['2026-08-10 12:00:00.001', '2026-08-12 12:00:00'],
    ['2026-08-14 11:59:59', '2026-08-15 12:00:00'],
    ['2026-08-14 18:00:00', '2026-08-16 12:00:00'],
    ['2026-08-16 13:30:00+02:00', '2026-08-17 12:00:00'],
    ['2026-12-31 16:00:00', '2027-01-02 12:00:00'],
]);

test('the next delivery is today until the delivery time has passed', function () {
    expect(Message::nextDeliveryAt(CarbonImmutable::parse('2026-08-12 11:59:00', 'UTC'))->toDateTimeString())
        ->toBe('2026-08-12 12:00:00')
        ->and(Message::nextDeliveryAt(CarbonImmutable::parse('2026-08-12 12:01:00', 'UTC'))->toDateTimeString())
        ->toBe('2026-08-13 12:00:00');
});

test('the schedule follows the configured delivery days', function () {
    config(['pennypost.delivery_days' => [CarbonImmutable::MONDAY, CarbonImmutable::THURSDAY]]);

    // Tuesday morning qualifies for Thursday.
    expect(Message::nextBatchFor(CarbonImmutable::parse('2026-08-11 10:00:00', 'UTC'))->toDateTimeString())
        ->toBe('2026-08-13 12:00:00')
        ->and(Message::deliveryDayNames())->toBe('Mondays and Thursdays');
});

test('the schedule is described in words', function () {
    expect(Message::scheduleDescription())->toBe(
        'The post arrives every day at 12:00 UTC. Each letter travels for at least 24 hours.'
    );
});
