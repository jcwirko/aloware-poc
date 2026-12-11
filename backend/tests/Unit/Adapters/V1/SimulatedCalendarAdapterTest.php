<?php

use App\Adapters\V1\SimulatedCalendarAdapter;
use App\Models\Booking;
use Illuminate\Support\Facades\Http;

test('returns a stable simulated event identifier without contacting an external provider', function () {
    Http::preventStrayRequests();
    $booking = new Booking;
    $booking->id = 42;
    $adapter = new SimulatedCalendarAdapter;

    $eventId = $adapter->createEvent($booking);

    expect($eventId)->toBe('simulated-42');
    expect($adapter->createEvent($booking))->toBe($eventId);
    Http::assertNothingSent();
});
