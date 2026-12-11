<?php

use App\Adapters\V1\SimulatedCalendarAdapter;
use App\Enums\BookingStatus;
use App\Factories\V1\BookingFactory;
use App\Models\Booking;
use App\Models\CalendarConnection;
use App\Repositories\V1\BookingRepository;
use App\Repositories\V1\CalendarConnectionRepository;
use App\Services\V1\BookingService;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

function bookingServiceScenario(): array
{
    $calendar = new CalendarConnection(['name' => 'Aloware Demo', 'provider' => 'fake']);
    $calendar->id = 1;
    $calendars = Mockery::mock(CalendarConnectionRepository::class);
    $calendars->shouldReceive('withLock')->once()->with('Aloware Demo', Mockery::type(Closure::class))
        ->andReturnUsing(fn ($name, $callback) => $callback($calendar));
    $bookings = Mockery::mock(BookingRepository::class);
    $factory = Mockery::mock(BookingFactory::class);
    $adapter = Mockery::mock(SimulatedCalendarAdapter::class);
    $candidate = new Booking(['contact_name' => 'Juan', 'starts_at' => '2026-12-14 18:00:00', 'ends_at' => '2026-12-14 18:30:00']);
    $candidate->contact_email = null;
    $candidate->idempotency_key = 'key';
    $factory->shouldReceive('make')->once()->andReturn($candidate);

    return [$calendars, $bookings, $factory, $adapter, $candidate, $calendar];
}

test('creates and confirms a free slot under the calendar lock', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-11T18:00:00Z'));
    [$calendars, $bookings, $factory, $adapter, $candidate] = bookingServiceScenario();
    $bookings->shouldReceive('findByKey')->once()->andReturnNull();
    $bookings->shouldReceive('blockingBetween')->once()->andReturn(new Collection);
    $bookings->shouldReceive('save')->twice()->with($candidate)->andReturnUsing(function (Booking $booking): Booking {
        $booking->id = 8;

        return $booking;
    });
    $adapter->shouldReceive('createEvent')->once()->with($candidate)->andReturn('simulated-8');

    $result = (new BookingService($calendars, $bookings, $factory, $adapter, config('booking')))->create(['idempotency_key' => 'key']);

    expect($result)->toBe($candidate);
    expect($result->status)->toBe(BookingStatus::Confirmed);
    expect($result->event_id)->toBe('simulated-8');
});

test('replays an existing operation without creating another event even after the start', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-15T18:00:00Z'));
    [$calendars, $bookings, $factory, $adapter, $candidate] = bookingServiceScenario();
    $existing = clone $candidate;
    $bookings->shouldReceive('findByKey')->once()->andReturn($existing);
    $bookings->shouldNotReceive('blockingBetween');
    $bookings->shouldNotReceive('save');
    $adapter->shouldNotReceive('createEvent');

    expect((new BookingService($calendars, $bookings, $factory, $adapter, config('booking')))->create(['idempotency_key' => 'key']))->toBe($existing);
});

test('rejects different content for an existing key without changing the reservation', function () {
    [$calendars, $bookings, $factory, $adapter, $candidate] = bookingServiceScenario();
    $existing = clone $candidate;
    $existing->contact_name = 'Another name';
    $bookings->shouldReceive('findByKey')->once()->andReturn($existing);
    $bookings->shouldNotReceive('save');
    $adapter->shouldNotReceive('createEvent');

    expect(fn () => (new BookingService($calendars, $bookings, $factory, $adapter, config('booking')))->create(['idempotency_key' => 'key']))->toThrow(ConflictHttpException::class);
});

test('rejects a conflicting interval without creating an event', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-11T18:00:00Z'));
    [$calendars, $bookings, $factory, $adapter] = bookingServiceScenario();
    $bookings->shouldReceive('findByKey')->once()->andReturnNull();
    $bookings->shouldReceive('blockingBetween')->once()->andReturn(new Collection([new Booking]));
    $bookings->shouldNotReceive('save');
    $adapter->shouldNotReceive('createEvent');

    expect(fn () => (new BookingService($calendars, $bookings, $factory, $adapter, config('booking')))->create(['idempotency_key' => 'key']))->toThrow(ConflictHttpException::class);
});

test('rejects a slot that starts while waiting for the calendar lock', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-14T18:00:00Z'));
    [$calendars, $bookings, $factory, $adapter] = bookingServiceScenario();
    $bookings->shouldReceive('findByKey')->once()->andReturnNull();
    $bookings->shouldNotReceive('save');
    $adapter->shouldNotReceive('createEvent');

    expect(fn () => (new BookingService($calendars, $bookings, $factory, $adapter, config('booking')))->create(['idempotency_key' => 'key']))->toThrow(ConflictHttpException::class);
});

test('does not confirm when simulated event creation fails', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-11T18:00:00Z'));
    [$calendars, $bookings, $factory, $adapter, $candidate] = bookingServiceScenario();
    $bookings->shouldReceive('findByKey')->once()->andReturnNull();
    $bookings->shouldReceive('blockingBetween')->once()->andReturn(new Collection);
    $bookings->shouldReceive('save')->once()->with($candidate)->andReturn($candidate);
    $adapter->shouldReceive('createEvent')->once()->andThrow(new RuntimeException('Simulation failed'));

    expect(fn () => (new BookingService($calendars, $bookings, $factory, $adapter, config('booking')))->create(['idempotency_key' => 'key']))->toThrow(RuntimeException::class, 'Simulation failed');
});

test('rejects an unsupported calendar provider before persisting a booking', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-11T18:00:00Z'));
    [$calendars, $bookings, $factory, $adapter, $candidate, $calendar] = bookingServiceScenario();
    $calendar->provider = 'google';
    $bookings->shouldReceive('findByKey')->once()->andReturnNull();
    $bookings->shouldReceive('blockingBetween')->once()->andReturn(new Collection);
    $bookings->shouldNotReceive('save');
    $adapter->shouldNotReceive('createEvent');

    expect(fn () => (new BookingService($calendars, $bookings, $factory, $adapter, config('booking')))->create(['idempotency_key' => 'key']))
        ->toThrow(LogicException::class, 'Only the simulated calendar provider is supported.');
});

test('does not create an event when persisting the initial reservation fails', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-11T18:00:00Z'));
    [$calendars, $bookings, $factory, $adapter, $candidate] = bookingServiceScenario();
    $bookings->shouldReceive('findByKey')->once()->andReturnNull();
    $bookings->shouldReceive('blockingBetween')->once()->andReturn(new Collection);
    $bookings->shouldReceive('save')->once()->with($candidate)->andThrow(new RuntimeException('Write failed.'));
    $adapter->shouldNotReceive('createEvent');

    expect(fn () => (new BookingService($calendars, $bookings, $factory, $adapter, config('booking')))->create(['idempotency_key' => 'key']))
        ->toThrow(RuntimeException::class, 'Write failed.');
});
