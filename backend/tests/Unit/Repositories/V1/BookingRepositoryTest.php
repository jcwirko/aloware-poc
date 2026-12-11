<?php

use App\Enums\BookingStatus;
use App\Models\Booking;
use App\Models\CalendarConnection;
use App\Repositories\V1\BookingRepository;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\ModelNotFoundException;

test('queries blocking intervals only for the selected calendar and time range', function () {
    $calendar = new CalendarConnection;
    $calendar->id = 7;
    $start = CarbonImmutable::parse('2026-12-14T17:00:00Z');
    $end = CarbonImmutable::parse('2026-12-15T02:00:00Z');
    $bookings = new Collection;
    $model = Mockery::mock(Booking::class);
    $query = Mockery::mock(Builder::class);
    $model->shouldReceive('newQuery')->once()->andReturn($query);
    $query->shouldReceive('where')->once()->with('calendar_connection_id', 7)->andReturnSelf();
    $query->shouldReceive('whereIn')->once()->with('status', [
        BookingStatus::Pending->value,
        BookingStatus::Confirmed->value,
        BookingStatus::Unknown->value,
    ])->andReturnSelf();
    $query->shouldReceive('where')->once()->with('starts_at', '<', $end)->andReturnSelf();
    $query->shouldReceive('where')->once()->with('ends_at', '>', $start)->andReturnSelf();
    $query->shouldReceive('get')->once()->with(['starts_at', 'ends_at'])->andReturn($bookings);

    $result = (new BookingRepository($model))->blockingBetween($calendar, $start, $end);

    expect($result)->toBe($bookings);
});

test('looks up an idempotency key only within the selected calendar', function (?Booking $booking) {
    $calendar = new CalendarConnection;
    $calendar->id = 7;
    $model = Mockery::mock(Booking::class);
    $query = Mockery::mock(Builder::class);
    $model->shouldReceive('newQuery')->once()->andReturn($query);
    $query->shouldReceive('where')->once()->with('calendar_connection_id', 7)->andReturnSelf();
    $query->shouldReceive('where')->once()->with('idempotency_key', 'operation-key')->andReturnSelf();
    $query->shouldReceive('first')->once()->andReturn($booking);

    $result = (new BookingRepository($model))->findByKey($calendar, 'operation-key');

    expect($result)->toBe($booking);
})->with([
    'existing operation' => [fn () => new Booking],
    'unknown operation' => [null],
]);

test('saves the supplied booking and returns that model', function () {
    $model = Mockery::mock(Booking::class);
    $booking = Mockery::mock(Booking::class);
    $booking->shouldReceive('save')->once()->andReturnTrue();

    $result = (new BookingRepository($model))->save($booking);

    expect($result)->toBe($booking);
});

test('propagates a failed booking write', function () {
    $model = Mockery::mock(Booking::class);
    $booking = Mockery::mock(Booking::class);
    $booking->shouldReceive('save')->once()->andThrow(new RuntimeException('Write failed.'));

    expect(fn () => (new BookingRepository($model))->save($booking))
        ->toThrow(RuntimeException::class, 'Write failed.');
});

test('returns a booking by id only within the selected calendar', function () {
    $calendar = new CalendarConnection;
    $calendar->id = 7;
    $booking = new Booking;
    $booking->id = 42;
    $model = Mockery::mock(Booking::class);
    $query = Mockery::mock(Builder::class);
    $model->shouldReceive('newQuery')->once()->andReturn($query);
    $query->shouldReceive('where')->once()->with('calendar_connection_id', 7)->andReturnSelf();
    $query->shouldReceive('whereKey')->once()->with('42')->andReturnSelf();
    $query->shouldReceive('firstOrFail')->once()->andReturn($booking);

    $result = (new BookingRepository($model))->findById($calendar, '42');

    expect($result)->toBe($booking);
});

test('propagates a missing booking instead of returning data from another calendar', function () {
    $calendar = new CalendarConnection;
    $calendar->id = 7;
    $model = Mockery::mock(Booking::class);
    $query = Mockery::mock(Builder::class);
    $model->shouldReceive('newQuery')->once()->andReturn($query);
    $query->shouldReceive('where')->once()->with('calendar_connection_id', 7)->andReturnSelf();
    $query->shouldReceive('whereKey')->once()->with('42')->andReturnSelf();
    $query->shouldReceive('firstOrFail')->once()->andThrow(ModelNotFoundException::class);

    expect(fn () => (new BookingRepository($model))->findById($calendar, '42'))
        ->toThrow(ModelNotFoundException::class);
});
