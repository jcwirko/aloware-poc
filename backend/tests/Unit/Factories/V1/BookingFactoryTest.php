<?php

use App\Enums\BookingStatus;
use App\Factories\V1\BookingFactory;
use App\Models\CalendarConnection;

test('builds an unsaved pending booking with UTC instants and a server selected calendar', function () {
    $calendar = new CalendarConnection;
    $calendar->id = 7;

    $booking = (new BookingFactory(config('booking')))->make($calendar, [
        'contact_name' => 'Juan Blariza',
        'starts_at' => '2026-12-14T10:00:00-08:00',
        'idempotency_key' => 'F62D38A5-E9C7-43ED-A410-D9B21C463CF2',
    ]);

    expect($booking->exists)->toBeFalse();
    expect($booking->calendar_connection_id)->toBe(7);
    expect($booking->contact_name)->toBe('Juan Blariza');
    expect($booking->contact_email)->toBeNull();
    expect($booking->status)->toBe(BookingStatus::Pending);
    expect($booking->idempotency_key)->toBe('f62d38a5-e9c7-43ed-a410-d9b21c463cf2');
    expect($booking->starts_at->toIso8601String())->toBe('2026-12-14T18:00:00+00:00');
    expect($booking->ends_at->toIso8601String())->toBe('2026-12-14T18:30:00+00:00');
});

test('retains the optional email when provided', function () {
    $calendar = new CalendarConnection;
    $calendar->id = 7;

    $booking = (new BookingFactory(config('booking')))->make($calendar, [
        'contact_name' => 'Juan Blariza',
        'contact_email' => 'juan@example.com',
        'starts_at' => '2026-12-14T10:00:00-08:00',
        'idempotency_key' => 'f62d38a5-e9c7-43ed-a410-d9b21c463cf2',
    ]);

    expect($booking->contact_email)->toBe('juan@example.com');
});

test('derives the end from the configured duration', function () {
    $calendar = new CalendarConnection;
    $calendar->id = 7;
    $settings = config('booking');
    $settings['duration_minutes'] = 60;

    $booking = (new BookingFactory($settings))->make($calendar, [
        'contact_name' => 'Juan Blariza',
        'starts_at' => '2027-07-05T09:00:00-07:00',
        'idempotency_key' => 'f62d38a5-e9c7-43ed-a410-d9b21c463cf2',
    ]);

    expect($booking->starts_at->toIso8601String())->toBe('2027-07-05T16:00:00+00:00');
    expect($booking->ends_at->toIso8601String())->toBe('2027-07-05T17:00:00+00:00');
});
