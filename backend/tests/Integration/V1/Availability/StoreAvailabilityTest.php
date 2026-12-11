<?php

use App\Enums\BookingStatus;
use App\Models\Booking;
use App\Models\CalendarConnection;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;

test('returns the full working day without authentication or private fields', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-11T18:00:00Z'));
    CalendarConnection::factory()->create(['name' => 'Aloware Demo']);
    Http::preventStrayRequests();
    Mail::fake();
    Queue::fake();

    $response = $this->postJson('/api/v1/internal/voice/availability', ['date' => '2026-12-14']);

    $response->assertOk()
        ->assertExactJsonStructure([
            'data' => [
                'date',
                'timezone',
                'duration_minutes',
                'slots' => ['*' => ['starts_at', 'ends_at']],
            ],
        ])
        ->assertJsonPath('data.date', '2026-12-14')
        ->assertJsonPath('data.timezone', 'America/Los_Angeles')
        ->assertJsonPath('data.duration_minutes', 30)
        ->assertJsonCount(18, 'data.slots')
        ->assertJsonPath('data.slots.0.starts_at', '2026-12-14T09:00:00-08:00')
        ->assertJsonPath('data.slots.0.ends_at', '2026-12-14T09:30:00-08:00')
        ->assertJsonPath('data.slots.17.starts_at', '2026-12-14T17:30:00-08:00')
        ->assertJsonPath('data.slots.17.ends_at', '2026-12-14T18:00:00-08:00');
    $this->assertDatabaseCount('calendar_connections', 1);
    $this->assertDatabaseCount('bookings', 0);
    $this->assertDatabaseCount('users', 0);
    Mail::assertNothingSent();
    Queue::assertNothingPushed();
});

test('returns 422 with an English validation error when the date is missing', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-11T18:00:00Z'));

    $response = $this->postJson('/api/v1/internal/voice/availability', []);

    $response->assertUnprocessable()
        ->assertJsonValidationErrors(['date' => 'The date field is required.']);
    $this->assertDatabaseCount('bookings', 0);
});

test('returns 422 when the date does not match a valid calendar date', function (string $date) {
    $this->travelTo(CarbonImmutable::parse('2026-12-11T18:00:00Z'));

    $response = $this->postJson('/api/v1/internal/voice/availability', ['date' => $date]);

    $response->assertUnprocessable()
        ->assertJsonValidationErrors(['date' => 'The date field must match the format Y-m-d.']);
})->with([
    'different format' => ['12/14/2026'],
    'nonexistent day' => ['2026-02-30'],
]);

test('returns 422 when the requested date is before today in Pacific time', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-11T18:00:00Z'));

    $response = $this->postJson('/api/v1/internal/voice/availability', ['date' => '2026-12-10']);

    $response->assertUnprocessable()
        ->assertJsonValidationErrors([
            'date' => 'The date field must be a date after or equal to 2026-12-11.',
        ]);
});

test('returns 422 when the date is not a string', function (mixed $date) {
    $this->travelTo(CarbonImmutable::parse('2026-12-11T18:00:00Z'));

    $response = $this->postJson('/api/v1/internal/voice/availability', ['date' => $date]);

    $response->assertUnprocessable()
        ->assertJsonValidationErrors(['date' => 'The date field must be a string.']);
})->with([
    'number' => [20261214],
    'boolean' => [true],
    'array' => [['2026-12-14']],
]);

test('returns 429 after sixty requests from the same IP in one minute', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-11T18:00:00Z'));

    for ($attempt = 0; $attempt < 60; $attempt++) {
        $this->postJson('/api/v1/internal/voice/availability', [])->assertUnprocessable();
    }

    $response = $this->postJson('/api/v1/internal/voice/availability', []);

    $response->assertTooManyRequests()->assertHeader('Retry-After');
    $this->assertDatabaseCount('bookings', 0);
});

test('returns no slots on weekends', function (string $date) {
    $this->travelTo(CarbonImmutable::parse('2026-12-11T18:00:00Z'));
    CalendarConnection::factory()->create(['name' => 'Aloware Demo']);

    $response = $this->postJson('/api/v1/internal/voice/availability', ['date' => $date]);

    $response->assertOk()
        ->assertJsonPath('data.date', $date)
        ->assertJsonPath('data.slots', []);
})->with([
    'Saturday' => ['2026-12-19'],
    'Sunday' => ['2026-12-20'],
]);

test('accepts the current Pacific date when UTC has already advanced to the next day', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-14T01:00:00Z'));
    CalendarConnection::factory()->create(['name' => 'Aloware Demo']);

    $response = $this->postJson('/api/v1/internal/voice/availability', ['date' => '2026-12-13']);

    $response->assertOk()
        ->assertJsonPath('data.date', '2026-12-13')
        ->assertJsonPath('data.slots', []);
});

test('excludes blocking bookings while keeping immediately adjacent slots free', function (BookingStatus $status) {
    $this->travelTo(CarbonImmutable::parse('2026-12-11T18:00:00Z'));
    $calendar = CalendarConnection::factory()->create(['name' => 'Aloware Demo']);
    Booking::factory()->for($calendar)->create([
        'starts_at' => '2026-12-14 18:00:00',
        'ends_at' => '2026-12-14 18:30:00',
        'status' => $status,
    ]);

    $response = $this->postJson('/api/v1/internal/voice/availability', ['date' => '2026-12-14']);

    $response->assertOk()
        ->assertJsonCount(17, 'data.slots')
        ->assertJsonPath('data.slots.1.starts_at', '2026-12-14T09:30:00-08:00')
        ->assertJsonPath('data.slots.1.ends_at', '2026-12-14T10:00:00-08:00')
        ->assertJsonPath('data.slots.2.starts_at', '2026-12-14T10:30:00-08:00');
    $this->assertDatabaseCount('bookings', 1);
})->with([
    'pending' => [BookingStatus::Pending],
    'confirmed' => [BookingStatus::Confirmed],
    'unknown' => [BookingStatus::Unknown],
]);

test('excludes both slots touched by a partially overlapping booking', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-11T18:00:00Z'));
    $calendar = CalendarConnection::factory()->create(['name' => 'Aloware Demo']);
    Booking::factory()->for($calendar)->create([
        'starts_at' => '2026-12-14 18:15:00',
        'ends_at' => '2026-12-14 18:45:00',
        'status' => BookingStatus::Confirmed,
    ]);

    $response = $this->postJson('/api/v1/internal/voice/availability', ['date' => '2026-12-14']);

    $response->assertOk()
        ->assertJsonCount(16, 'data.slots')
        ->assertJsonPath('data.slots.2.starts_at', '2026-12-14T11:00:00-08:00');
});

test('does not block availability for failed bookings', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-11T18:00:00Z'));
    $calendar = CalendarConnection::factory()->create(['name' => 'Aloware Demo']);
    Booking::factory()->for($calendar)->create([
        'starts_at' => '2026-12-14 18:00:00',
        'ends_at' => '2026-12-14 18:30:00',
        'status' => BookingStatus::Failed,
    ]);

    $response = $this->postJson('/api/v1/internal/voice/availability', ['date' => '2026-12-14']);

    $response->assertOk()
        ->assertJsonCount(18, 'data.slots')
        ->assertJsonPath('data.slots.2.starts_at', '2026-12-14T10:00:00-08:00');
});

test('ignores bookings from other calendars', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-11T18:00:00Z'));
    CalendarConnection::factory()->create(['name' => 'Aloware Demo']);
    Booking::factory()->create([
        'starts_at' => '2026-12-14 17:00:00',
        'ends_at' => '2026-12-15 02:00:00',
        'status' => BookingStatus::Confirmed,
    ]);

    $response = $this->postJson('/api/v1/internal/voice/availability', ['date' => '2026-12-14']);

    $response->assertOk()->assertJsonCount(18, 'data.slots');
});

test('only returns slots whose start time is strictly in the future', function (string $now, int $count, ?string $firstStart) {
    $this->travelTo(CarbonImmutable::parse($now));
    CalendarConnection::factory()->create(['name' => 'Aloware Demo']);

    $response = $this->postJson('/api/v1/internal/voice/availability', ['date' => '2026-12-14']);

    $response->assertOk()
        ->assertJsonCount($count, 'data.slots')
        ->assertJsonPath('data.slots.0.starts_at', $firstStart);
})->with([
    'during a slot' => ['2026-12-14T17:10:00Z', 17, '2026-12-14T09:30:00-08:00'],
    'at an exact slot start' => ['2026-12-14T17:30:00Z', 16, '2026-12-14T10:00:00-08:00'],
    'after closing' => ['2026-12-15T02:00:00Z', 0, null],
]);

test('uses daylight saving time when returning summer appointments', function () {
    $this->travelTo(CarbonImmutable::parse('2027-07-02T16:00:00Z'));
    CalendarConnection::factory()->create(['name' => 'Aloware Demo']);

    $response = $this->postJson('/api/v1/internal/voice/availability', ['date' => '2027-07-05']);

    $response->assertOk()
        ->assertJsonCount(18, 'data.slots')
        ->assertJsonPath('data.slots.0.starts_at', '2027-07-05T09:00:00-07:00')
        ->assertJsonPath('data.slots.17.ends_at', '2027-07-05T18:00:00-07:00');
});

test('returns no slots when the entire working day is booked', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-11T18:00:00Z'));
    $calendar = CalendarConnection::factory()->create(['name' => 'Aloware Demo']);
    Booking::factory()->for($calendar)->create([
        'starts_at' => '2026-12-14 17:00:00',
        'ends_at' => '2026-12-15 02:00:00',
        'status' => BookingStatus::Confirmed,
    ]);

    $response = $this->postJson('/api/v1/internal/voice/availability', ['date' => '2026-12-14']);

    $response->assertOk()->assertJsonPath('data.slots', []);
});

test('uses the server calendar and schedule instead of unvalidated client overrides', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-11T18:00:00Z'));
    $calendar = CalendarConnection::factory()->create(['name' => 'Aloware Demo']);
    $otherCalendar = CalendarConnection::factory()->create();
    Booking::factory()->for($calendar)->create([
        'starts_at' => '2026-12-14 17:00:00',
        'ends_at' => '2026-12-14 17:30:00',
        'status' => BookingStatus::Confirmed,
    ]);

    $response = $this->postJson('/api/v1/internal/voice/availability', [
        'date' => '2026-12-14',
        'calendar_connection_id' => $otherCalendar->id,
        'timezone' => 'Asia/Tokyo',
        'duration_minutes' => 60,
    ]);

    $response->assertOk()
        ->assertJsonPath('data.timezone', 'America/Los_Angeles')
        ->assertJsonPath('data.duration_minutes', 30)
        ->assertJsonCount(17, 'data.slots')
        ->assertJsonPath('data.slots.0.starts_at', '2026-12-14T09:30:00-08:00');
    $this->assertDatabaseCount('calendar_connections', 2);
    $this->assertDatabaseCount('bookings', 1);
});

test('returns 404 when the configured calendar does not exist', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-11T18:00:00Z'));

    $response = $this->postJson('/api/v1/internal/voice/availability', ['date' => '2026-12-14']);

    $response->assertNotFound();
    $this->assertDatabaseCount('calendar_connections', 0);
    $this->assertDatabaseCount('bookings', 0);
});
