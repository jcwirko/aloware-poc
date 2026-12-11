<?php

use App\Models\Booking;
use App\Models\CalendarConnection;
use App\Repositories\V1\BookingRepository;
use App\Repositories\V1\CalendarConnectionRepository;
use App\Rules\V1\BookableStart;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\ModelNotFoundException;

test('accepts future slots with explicit offsets including UTC and daylight saving time', function (string $start) {
    $this->travelTo(CarbonImmutable::parse('2026-12-11T18:00:00Z'));
    $bookings = Mockery::mock(BookingRepository::class);
    $calendars = Mockery::mock(CalendarConnectionRepository::class);
    $bookings->shouldNotReceive('findByKey');
    $errors = [];

    (new BookableStart($bookings, $calendars, config('booking')))->validate('starts_at', $start, function ($message) use (&$errors) {
        $errors[] = $message;
    });

    expect($errors)->toBe([]);
})->with(['2026-12-14T10:00:00-08:00', '2026-12-14T18:00:00Z', '2027-07-05T09:00:00-07:00', '2026-12-14T17:30:00-08:00']);

test('rejects malformed dates and times outside the configured schedule', function (mixed $start) {
    $this->travelTo(CarbonImmutable::parse('2026-12-11T18:00:00Z'));
    $bookings = Mockery::mock(BookingRepository::class);
    $calendars = Mockery::mock(CalendarConnectionRepository::class);
    $errors = [];

    (new BookableStart($bookings, $calendars, config('booking')))->validate('starts_at', $start, function ($message) use (&$errors) {
        $errors[] = $message;
    });

    expect($errors)->toHaveCount(1);
})->with(['2026-02-30T10:00:00-08:00', '2026-12-14T10:00:00', '2026-12-14', 'invalid', '2026-12-19T10:00:00-08:00', '2026-12-14T08:30:00-08:00', '2026-12-14T18:00:00-08:00', '2026-12-14T10:15:00-08:00', '2026-12-14T10:00:01-08:00', 123]);

test('rejects a past start without an existing operation', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-14T19:00:00Z'));
    $bookings = Mockery::mock(BookingRepository::class);
    $calendars = Mockery::mock(CalendarConnectionRepository::class);
    $calendar = new CalendarConnection;
    $calendars->shouldReceive('findByName')->once()->with('Aloware Demo')->andReturn($calendar);
    $bookings->shouldReceive('findByKey')->once()->with($calendar, 'operation')->andReturnNull();
    $rule = new BookableStart($bookings, $calendars, config('booking'));
    $errors = [];

    $rule->setData(['idempotency_key' => 'operation'])->validate('starts_at', '2026-12-14T10:00:00-08:00', function ($message) use (&$errors) {
        $errors[] = $message;
    });

    expect($errors)->toBe(['The starts_at field must be in the future.']);
});

test('allows a historical timestamp to reach the idempotency comparison for an existing operation', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-14T19:00:00Z'));
    $bookings = Mockery::mock(BookingRepository::class);
    $calendars = Mockery::mock(CalendarConnectionRepository::class);
    $calendar = new CalendarConnection;
    $calendars->shouldReceive('findByName')->once()->with('Aloware Demo')->andReturn($calendar);
    $bookings->shouldReceive('findByKey')->once()->with($calendar, 'operation')->andReturn(new Booking);
    $rule = new BookableStart($bookings, $calendars, config('booking'));
    $errors = [];

    $rule->setData(['idempotency_key' => 'operation'])->validate('starts_at', '2026-12-14T10:00:00-08:00', function ($message) use (&$errors) {
        $errors[] = $message;
    });

    expect($errors)->toBe([]);
});

test('rejects a historical timestamp when no operation key was supplied', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-14T19:00:00Z'));
    $bookings = Mockery::mock(BookingRepository::class);
    $calendars = Mockery::mock(CalendarConnectionRepository::class);
    $bookings->shouldNotReceive('findByKey');
    $calendars->shouldNotReceive('findByName');
    $errors = [];

    (new BookableStart($bookings, $calendars, config('booking')))->validate('starts_at', '2026-12-14T10:00:00-08:00', function ($message) use (&$errors) {
        $errors[] = $message;
    });

    expect($errors)->toBe(['The starts_at field must be in the future.']);
});

test('rejects a historical timestamp when there is no calendar to replay from', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-14T19:00:00Z'));
    $bookings = Mockery::mock(BookingRepository::class);
    $calendars = Mockery::mock(CalendarConnectionRepository::class);
    $calendars->shouldReceive('findByName')->once()->andThrow(ModelNotFoundException::class);
    $bookings->shouldNotReceive('findByKey');
    $errors = [];
    $rule = new BookableStart($bookings, $calendars, config('booking'));

    $rule->setData(['idempotency_key' => 'key'])->validate('starts_at', '2026-12-14T10:00:00-08:00', function ($message) use (&$errors) {
        $errors[] = $message;
    });

    expect($errors)->toBe(['The starts_at field must be in the future.']);
});

test('rejects a non positive configured meeting duration without querying reservations', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-11T18:00:00Z'));
    $settings = config('booking');
    $settings['duration_minutes'] = 0;
    $bookings = Mockery::mock(BookingRepository::class);
    $bookings->shouldNotReceive('findByKey');
    $calendars = Mockery::mock(CalendarConnectionRepository::class);
    $errors = [];

    (new BookableStart($bookings, $calendars, $settings))->validate('starts_at', '2026-12-14T10:00:00-08:00', function ($message) use (&$errors) {
        $errors[] = $message;
    });

    expect($errors)->toHaveCount(1);
});
