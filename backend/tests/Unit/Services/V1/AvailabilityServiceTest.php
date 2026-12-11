<?php

use App\Models\Booking;
use App\Models\CalendarConnection;
use App\Repositories\V1\BookingRepository;
use App\Repositories\V1\CalendarConnectionRepository;
use App\Services\V1\AvailabilityService;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\ModelNotFoundException;

test('returns back to back future slots within the configured working hours', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-13T12:00:00Z'));
    $calendar = new CalendarConnection;
    $calendars = Mockery::mock(CalendarConnectionRepository::class);
    $calendars->shouldReceive('findByName')->once()->with('Aloware Demo')->andReturn($calendar);
    $bookings = Mockery::mock(BookingRepository::class);
    $bookings->shouldReceive('blockingBetween')->once()->with(
        $calendar,
        Mockery::on(fn (CarbonImmutable $start): bool => $start->toIso8601String() === '2026-12-14T17:00:00+00:00'),
        Mockery::on(fn (CarbonImmutable $end): bool => $end->toIso8601String() === '2026-12-15T02:00:00+00:00'),
    )->andReturn(new Collection);

    $result = (new AvailabilityService($calendars, $bookings, config('booking')))->forDate('2026-12-14');

    expect($result['slots'])->toHaveCount(18);
    expect($result['slots'][0])->toBe([
        'starts_at' => '2026-12-14T09:00:00-08:00',
        'ends_at' => '2026-12-14T09:30:00-08:00',
    ]);
    expect($result['slots'][17])->toBe([
        'starts_at' => '2026-12-14T17:30:00-08:00',
        'ends_at' => '2026-12-14T18:00:00-08:00',
    ]);
});

test('returns no slots on a non working day without querying bookings', function () {
    $calendar = new CalendarConnection;
    $calendars = Mockery::mock(CalendarConnectionRepository::class);
    $calendars->shouldReceive('findByName')->once()->andReturn($calendar);
    $bookings = Mockery::mock(BookingRepository::class);
    $bookings->shouldNotReceive('blockingBetween');

    $result = (new AvailabilityService($calendars, $bookings, config('booking')))->forDate('2026-12-19');

    expect($result['slots'])->toBe([]);
});

test('excludes intersecting bookings but allows adjacent slots', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-13T12:00:00Z'));
    $calendar = new CalendarConnection;
    $busy = new Booking([
        'starts_at' => '2026-12-14 17:30:00',
        'ends_at' => '2026-12-14 18:00:00',
    ]);
    $calendars = Mockery::mock(CalendarConnectionRepository::class);
    $calendars->shouldReceive('findByName')->once()->andReturn($calendar);
    $bookings = Mockery::mock(BookingRepository::class);
    $bookings->shouldReceive('blockingBetween')->once()->andReturn(new Collection([$busy]));

    $result = (new AvailabilityService($calendars, $bookings, config('booking')))->forDate('2026-12-14');

    expect($result['slots'])->toHaveCount(17);
    expect(array_column($result['slots'], 'starts_at'))
        ->toContain('2026-12-14T09:00:00-08:00', '2026-12-14T10:00:00-08:00')
        ->not->toContain('2026-12-14T09:30:00-08:00');
});

test('excludes slots that have already started', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-14T18:00:00Z'));
    $calendars = Mockery::mock(CalendarConnectionRepository::class);
    $calendars->shouldReceive('findByName')->once()->andReturn(new CalendarConnection);
    $bookings = Mockery::mock(BookingRepository::class);
    $bookings->shouldReceive('blockingBetween')->once()->andReturn(new Collection);

    $result = (new AvailabilityService($calendars, $bookings, config('booking')))->forDate('2026-12-14');

    expect($result['slots'])->toHaveCount(15);
    expect($result['slots'][0]['starts_at'])->toBe('2026-12-14T10:30:00-08:00');
});

test('propagates a missing configured calendar', function () {
    $calendars = Mockery::mock(CalendarConnectionRepository::class);
    $calendars->shouldReceive('findByName')->once()->andThrow(ModelNotFoundException::class);
    $bookings = Mockery::mock(BookingRepository::class);
    $bookings->shouldNotReceive('blockingBetween');

    expect(fn () => (new AvailabilityService($calendars, $bookings, config('booking')))->forDate('2026-12-14'))
        ->toThrow(ModelNotFoundException::class);
});

test('rejects a non positive meeting duration before querying the database', function () {
    $settings = config('booking');
    $settings['duration_minutes'] = 0;
    $calendars = Mockery::mock(CalendarConnectionRepository::class);
    $calendars->shouldNotReceive('findByName');
    $bookings = Mockery::mock(BookingRepository::class);
    $bookings->shouldNotReceive('blockingBetween');

    expect(fn () => (new AvailabilityService($calendars, $bookings, $settings))->forDate('2026-12-14'))
        ->toThrow(LogicException::class, 'Meeting duration must be greater than zero.');
});

test('rejects working hours that close before opening', function () {
    $settings = config('booking');
    $settings['closing_time'] = '08:00';
    $calendars = Mockery::mock(CalendarConnectionRepository::class);
    $calendars->shouldReceive('findByName')->once()->andReturn(new CalendarConnection);
    $bookings = Mockery::mock(BookingRepository::class);
    $bookings->shouldNotReceive('blockingBetween');

    expect(fn () => (new AvailabilityService($calendars, $bookings, $settings))->forDate('2026-12-14'))
        ->toThrow(LogicException::class, 'Closing time must be after opening time.');
});
