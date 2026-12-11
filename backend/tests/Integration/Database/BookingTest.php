<?php

use App\Enums\BookingStatus;
use App\Models\Booking;
use App\Models\CalendarConnection;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;

test('keeps each calendar linked to its own bookings', function () {
    $calendar = CalendarConnection::factory()->create();
    $booking = Booking::factory()->for($calendar)->create();
    Booking::factory()->create();

    $bookings = $calendar->bookings;

    expect($bookings->modelKeys())->toBe([$booking->id]);
    expect($booking->calendarConnection->is($calendar))->toBeTrue();
});

test('persists UTC booking times and allows an omitted reason', function () {
    $booking = Booking::factory()->create([
        'starts_at' => '2026-12-14 17:00:00',
        'ends_at' => '2026-12-14 17:30:00',
    ]);

    $booking->refresh();

    expect($booking->starts_at)->toBeInstanceOf(CarbonImmutable::class);
    expect($booking->starts_at->toIso8601String())->toBe('2026-12-14T17:00:00+00:00');
    expect($booking->ends_at)->toBeInstanceOf(CarbonImmutable::class);
    expect($booking->ends_at->toIso8601String())->toBe('2026-12-14T17:30:00+00:00');
    expect($booking->reason)->toBeNull();
});

test('defaults new database bookings to pending', function () {
    $calendar = CalendarConnection::factory()->create();
    $booking = Booking::factory()->make(['calendar_connection_id' => $calendar->id]);
    unset($booking->status);

    $booking->save();
    $booking->refresh();

    expect($booking->status)->toBe(BookingStatus::Pending);
});

test('can persist a booking without an email address', function () {
    $booking = Booking::factory()->create(['contact_name' => 'Jane Doe']);

    $booking->refresh();

    expect($booking->contact_name)->toBe('Jane Doe');
    expect($booking->contact_email)->toBeNull();
    $this->assertModelExists($booking);
});

test('persists each booking status as its domain enum', function (BookingStatus $status) {
    $booking = Booking::factory()->create(['status' => $status]);

    $booking->refresh();

    expect($booking->status)->toBe($status);
})->with([
    'pending' => [BookingStatus::Pending],
    'confirmed' => [BookingStatus::Confirmed],
    'failed' => [BookingStatus::Failed],
    'unknown' => [BookingStatus::Unknown],
]);

test('rejects a repeated idempotency key on the same calendar', function () {
    $calendar = CalendarConnection::factory()->create();
    Booking::factory()->for($calendar)->create(['idempotency_key' => 'demo-operation-1']);

    expect(fn () => Booking::factory()->for($calendar)->create([
        'idempotency_key' => 'demo-operation-1',
    ]))->toThrow(QueryException::class);

    $this->assertDatabaseCount('bookings', 1);
});

test('allows the same idempotency key on different calendars', function () {
    Booking::factory()->create(['idempotency_key' => 'demo-operation-1']);

    Booking::factory()->create(['idempotency_key' => 'demo-operation-1']);

    $this->assertDatabaseCount('bookings', 2);
});

test('rejects a booking whose calendar does not exist', function () {
    expect(fn () => Booking::factory()->create([
        'calendar_connection_id' => 999,
    ]))->toThrow(QueryException::class);

    $this->assertDatabaseCount('bookings', 0);
});

test('preserves bookings by restricting deletion of their calendar', function () {
    $calendar = CalendarConnection::factory()->create();
    $booking = Booking::factory()->for($calendar)->create();

    expect(fn () => $calendar->delete())->toThrow(QueryException::class);

    $this->assertModelExists($calendar);
    $this->assertModelExists($booking);
});
