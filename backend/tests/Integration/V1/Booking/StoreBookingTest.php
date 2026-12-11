<?php

use App\Adapters\V1\SimulatedCalendarAdapter;
use App\Enums\BookingStatus;
use App\Models\Booking;
use App\Models\CalendarConnection;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Http;

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-11T18:00:00Z'));
});

test('creates a confirmed simulated booking without authentication or an email', function () {
    $calendar = CalendarConnection::factory()->create(['name' => 'Aloware Demo']);
    Http::preventStrayRequests();

    $response = $this->postJson('/api/v1/internal/voice/bookings', [
        'contact_name' => 'Juan Blariza',
        'starts_at' => '2026-12-14T10:00:00-08:00',
    ], ['Idempotency-Key' => '94579d5a-a414-4bcd-a0f5-10274d342f90']);

    $response->assertCreated()
        ->assertExactJsonStructure(['data' => ['id', 'status', 'starts_at', 'ends_at', 'event_id', 'timezone']])
        ->assertJsonPath('data.status', 'confirmed')
        ->assertJsonPath('data.timezone', 'America/Los_Angeles');
    $booking = Booking::findOrFail($response->json('data.id'));
    expect($booking->calendar_connection_id)->toBe($calendar->id);
    expect($booking->contact_name)->toBe('Juan Blariza');
    expect($booking->contact_email)->toBeNull();
    expect($booking->starts_at->utc()->toDateTimeString())->toBe('2026-12-14 18:00:00');
    expect($booking->ends_at->utc()->toDateTimeString())->toBe('2026-12-14 18:30:00');
    expect($booking->event_id)->toBeString()->not->toBeEmpty();
    $response->assertJsonPath('data.event_id', $booking->event_id);
    $this->assertDatabaseCount('bookings', 1);
});

test('stores the optional email without returning contact details', function () {
    CalendarConnection::factory()->create(['name' => 'Aloware Demo']);

    $response = $this->postJson('/api/v1/internal/voice/bookings', [
        'contact_name' => 'Juan Blariza',
        'contact_email' => 'juan@example.com',
        'starts_at' => '2026-12-14T10:00:00-08:00',
    ], ['Idempotency-Key' => '94579d5a-a414-4bcd-a0f5-10274d342f90']);

    $response->assertCreated()->assertJsonMissing(['contact_email' => 'juan@example.com']);
    $this->assertDatabaseHas('bookings', ['contact_email' => 'juan@example.com']);
});

test('replays the same operation with the same booking and simulated event', function () {
    CalendarConnection::factory()->create(['name' => 'Aloware Demo']);
    $payload = ['contact_name' => 'Juan Blariza', 'starts_at' => '2026-12-14T10:00:00-08:00'];
    $headers = ['Idempotency-Key' => '94579d5a-a414-4bcd-a0f5-10274d342f90'];
    $first = $this->postJson('/api/v1/internal/voice/bookings', $payload, $headers)->assertCreated();

    $response = $this->postJson('/api/v1/internal/voice/bookings', $payload, $headers);

    $response->assertOk()->assertExactJson($first->json());
    $this->assertDatabaseCount('bookings', 1);
});

test('returns 409 when an idempotency key is reused with changed booking data', function (array $changes) {
    CalendarConnection::factory()->create(['name' => 'Aloware Demo']);
    $payload = ['contact_name' => 'Juan Blariza', 'starts_at' => '2026-12-14T10:00:00-08:00'];
    $headers = ['Idempotency-Key' => '94579d5a-a414-4bcd-a0f5-10274d342f90'];
    $first = $this->postJson('/api/v1/internal/voice/bookings', $payload, $headers)->assertCreated();

    $response = $this->postJson('/api/v1/internal/voice/bookings', array_replace($payload, $changes), $headers);

    $response->assertConflict();
    $this->assertDatabaseCount('bookings', 1);
    $this->assertDatabaseHas('bookings', ['id' => $first->json('data.id'), 'contact_name' => 'Juan Blariza']);
})->with([
    'changed name' => [['contact_name' => 'Another Contact']],
    'changed time' => [['starts_at' => '2026-12-14T11:00:00-08:00']],
    'added email' => [['contact_email' => 'another@example.com']],
]);

test('replays an existing operation after its appointment start has passed', function () {
    CalendarConnection::factory()->create(['name' => 'Aloware Demo']);
    $payload = ['contact_name' => 'Juan Blariza', 'starts_at' => '2026-12-14T10:00:00-08:00'];
    $headers = ['Idempotency-Key' => '94579d5a-a414-4bcd-a0f5-10274d342f90'];
    $first = $this->postJson('/api/v1/internal/voice/bookings', $payload, $headers)->assertCreated();
    $this->travelTo(CarbonImmutable::parse('2026-12-15T18:00:00Z'));

    $response = $this->postJson('/api/v1/internal/voice/bookings', $payload, $headers);

    $response->assertOk()->assertExactJson($first->json());
    $this->assertDatabaseCount('bookings', 1);
});

test('accepts an equivalent UTC instant on an existing operation', function () {
    CalendarConnection::factory()->create(['name' => 'Aloware Demo']);
    $payload = ['contact_name' => 'Juan Blariza', 'starts_at' => '2026-12-14T10:00:00-08:00'];
    $headers = ['Idempotency-Key' => '94579d5a-a414-4bcd-a0f5-10274d342f90'];
    $first = $this->postJson('/api/v1/internal/voice/bookings', $payload, $headers)->assertCreated();

    $response = $this->postJson('/api/v1/internal/voice/bookings', [
        'contact_name' => 'Juan Blariza',
        'starts_at' => '2026-12-14T18:00:00+00:00',
    ], $headers);

    $response->assertOk()->assertExactJson($first->json());
    $this->assertDatabaseCount('bookings', 1);
});

test('returns 409 when another operation overlaps a blocking booking', function (BookingStatus $status) {
    $calendar = CalendarConnection::factory()->create(['name' => 'Aloware Demo']);
    Booking::factory()->for($calendar)->create([
        'starts_at' => '2026-12-14 18:15:00',
        'ends_at' => '2026-12-14 18:45:00',
        'status' => $status,
    ]);

    $response = $this->postJson('/api/v1/internal/voice/bookings', [
        'contact_name' => 'Juan Blariza',
        'starts_at' => '2026-12-14T10:00:00-08:00',
    ], ['Idempotency-Key' => '94579d5a-a414-4bcd-a0f5-10274d342f90']);

    $response->assertConflict();
    $this->assertDatabaseCount('bookings', 1);
})->with([
    'pending' => [BookingStatus::Pending],
    'confirmed' => [BookingStatus::Confirmed],
    'unknown' => [BookingStatus::Unknown],
]);

test('allows booking a slot previously occupied by a failed operation', function () {
    $calendar = CalendarConnection::factory()->create(['name' => 'Aloware Demo']);
    Booking::factory()->for($calendar)->create([
        'starts_at' => '2026-12-14 18:00:00',
        'ends_at' => '2026-12-14 18:30:00',
        'status' => BookingStatus::Failed,
    ]);

    $response = $this->postJson('/api/v1/internal/voice/bookings', [
        'contact_name' => 'Juan Blariza',
        'starts_at' => '2026-12-14T10:00:00-08:00',
    ], ['Idempotency-Key' => '94579d5a-a414-4bcd-a0f5-10274d342f90']);

    $response->assertCreated();
    $this->assertDatabaseCount('bookings', 2);
});

test('allows immediately adjacent reservations', function () {
    $calendar = CalendarConnection::factory()->create(['name' => 'Aloware Demo']);
    Booking::factory()->for($calendar)->create([
        'starts_at' => '2026-12-14 17:30:00',
        'ends_at' => '2026-12-14 18:00:00',
        'status' => BookingStatus::Confirmed,
    ]);

    $response = $this->postJson('/api/v1/internal/voice/bookings', [
        'contact_name' => 'Juan Blariza',
        'starts_at' => '2026-12-14T10:00:00-08:00',
    ], ['Idempotency-Key' => '94579d5a-a414-4bcd-a0f5-10274d342f90']);

    $response->assertCreated();
    $this->assertDatabaseCount('bookings', 2);
});

test('removes the newly booked slot from availability', function () {
    CalendarConnection::factory()->create(['name' => 'Aloware Demo']);
    $this->postJson('/api/v1/internal/voice/bookings', [
        'contact_name' => 'Juan Blariza',
        'starts_at' => '2026-12-14T10:00:00-08:00',
    ], ['Idempotency-Key' => '94579d5a-a414-4bcd-a0f5-10274d342f90'])->assertCreated();

    $response = $this->postJson('/api/v1/internal/voice/availability', ['date' => '2026-12-14']);

    $response->assertOk()->assertJsonCount(17, 'data.slots');
    expect(array_column($response->json('data.slots'), 'starts_at'))->not->toContain('2026-12-14T10:00:00-08:00');
});

test('returns 422 for missing required booking fields and idempotency header', function () {
    $response = $this->postJson('/api/v1/internal/voice/bookings', []);

    $response->assertUnprocessable()->assertJsonValidationErrors(['contact_name', 'starts_at', 'idempotency_key']);
    $this->assertDatabaseCount('bookings', 0);
});

test('returns 422 for an invalid booking input', function (array $changes, string $field) {
    $payload = array_replace([
        'contact_name' => 'Juan Blariza',
        'starts_at' => '2026-12-14T10:00:00-08:00',
    ], $changes);

    $response = $this->postJson('/api/v1/internal/voice/bookings', $payload, [
        'Idempotency-Key' => '94579d5a-a414-4bcd-a0f5-10274d342f90',
    ]);

    $response->assertUnprocessable()->assertJsonValidationErrors([$field]);
    $this->assertDatabaseCount('bookings', 0);
})->with([
    'blank name' => [['contact_name' => '  '], 'contact_name'],
    'oversized name' => [['contact_name' => str_repeat('a', 256)], 'contact_name'],
    'invalid email' => [['contact_email' => 'not-an-email'], 'contact_email'],
    'missing offset' => [['starts_at' => '2026-12-14T10:00:00'], 'starts_at'],
    'invalid datetime' => [['starts_at' => 'tomorrow'], 'starts_at'],
    'past datetime' => [['starts_at' => '2026-12-10T10:00:00-08:00'], 'starts_at'],
    'current instant' => [['starts_at' => '2026-12-11T10:00:00-08:00'], 'starts_at'],
    'weekend' => [['starts_at' => '2026-12-12T10:00:00-08:00'], 'starts_at'],
    'before opening' => [['starts_at' => '2026-12-14T08:30:00-08:00'], 'starts_at'],
    'at closing' => [['starts_at' => '2026-12-14T18:00:00-08:00'], 'starts_at'],
    'unaligned time' => [['starts_at' => '2026-12-14T10:15:00-08:00'], 'starts_at'],
    'unaligned seconds' => [['starts_at' => '2026-12-14T10:00:01-08:00'], 'starts_at'],
]);

test('returns 422 when the idempotency header is not a UUID', function () {
    $response = $this->postJson('/api/v1/internal/voice/bookings', [
        'contact_name' => 'Juan Blariza',
        'starts_at' => '2026-12-14T10:00:00-08:00',
    ], ['Idempotency-Key' => 'invalid']);

    $response->assertUnprocessable()->assertJsonValidationErrors(['idempotency_key']);
    $this->assertDatabaseCount('bookings', 0);
});

test('does not accept a body idempotency key instead of the header', function () {
    $response = $this->postJson('/api/v1/internal/voice/bookings', [
        'contact_name' => 'Juan Blariza',
        'starts_at' => '2026-12-14T10:00:00-08:00',
        'idempotency_key' => '94579d5a-a414-4bcd-a0f5-10274d342f90',
    ]);

    $response->assertUnprocessable()->assertJsonValidationErrors(['idempotency_key']);
    $this->assertDatabaseCount('bookings', 0);
});

test('uses only the server calendar duration and status', function () {
    $calendar = CalendarConnection::factory()->create(['name' => 'Aloware Demo']);
    $other = CalendarConnection::factory()->create();

    $response = $this->postJson('/api/v1/internal/voice/bookings', [
        'contact_name' => 'Juan Blariza',
        'starts_at' => '2026-12-14T10:00:00-08:00',
        'ends_at' => '2026-12-14T14:00:00-08:00',
        'calendar_connection_id' => $other->id,
        'timezone' => 'Asia/Tokyo',
        'duration_minutes' => 240,
        'status' => 'failed',
        'event_id' => 'client-event',
    ], ['Idempotency-Key' => '94579d5a-a414-4bcd-a0f5-10274d342f90']);

    $response->assertCreated()->assertJsonPath('data.status', 'confirmed');
    $booking = Booking::findOrFail($response->json('data.id'));
    expect($booking->calendar_connection_id)->toBe($calendar->id);
    expect($booking->ends_at->utc()->toDateTimeString())->toBe('2026-12-14 18:30:00');
    expect($booking->event_id)->not->toBe('client-event');
});

test('returns 404 when the configured booking calendar is missing', function () {
    $response = $this->postJson('/api/v1/internal/voice/bookings', [
        'contact_name' => 'Juan Blariza',
        'starts_at' => '2026-12-14T10:00:00-08:00',
    ], ['Idempotency-Key' => '94579d5a-a414-4bcd-a0f5-10274d342f90']);

    $response->assertNotFound();
    $this->assertDatabaseCount('bookings', 0);
});

test('rolls back the pending booking when the simulated calendar fails', function () {
    CalendarConnection::factory()->create(['name' => 'Aloware Demo']);
    $this->mock(SimulatedCalendarAdapter::class, function ($mock) {
        $mock->shouldReceive('createEvent')->once()->andThrow(new RuntimeException('Simulated calendar failure.'));
    });

    $response = $this->postJson('/api/v1/internal/voice/bookings', [
        'contact_name' => 'Juan Blariza',
        'starts_at' => '2026-12-14T10:00:00-08:00',
    ], ['Idempotency-Key' => '94579d5a-a414-4bcd-a0f5-10274d342f90']);

    $response->assertInternalServerError();
    $this->assertDatabaseCount('bookings', 0);
});

test('isolates idempotency keys to the selected calendar when names are duplicated', function () {
    $calendar = CalendarConnection::factory()->create(['name' => 'Aloware Demo']);
    $duplicateCalendar = CalendarConnection::factory()->create(['name' => 'Aloware Demo']);
    Booking::factory()->for($duplicateCalendar)->create([
        'contact_name' => 'Another Contact',
        'starts_at' => '2026-12-14 18:00:00',
        'ends_at' => '2026-12-14 18:30:00',
        'status' => BookingStatus::Confirmed,
        'idempotency_key' => '94579d5a-a414-4bcd-a0f5-10274d342f90',
    ]);

    $response = $this->postJson('/api/v1/internal/voice/bookings', [
        'contact_name' => 'Juan Blariza',
        'starts_at' => '2026-12-14T10:00:00-08:00',
    ], ['Idempotency-Key' => '94579d5a-a414-4bcd-a0f5-10274d342f90']);

    $response->assertCreated();
    $this->assertDatabaseHas('bookings', [
        'id' => $response->json('data.id'),
        'calendar_connection_id' => $calendar->id,
        'contact_name' => 'Juan Blariza',
    ]);
    $this->assertDatabaseCount('bookings', 2);
});

test('replays a UUID idempotency header regardless of letter case', function () {
    CalendarConnection::factory()->create(['name' => 'Aloware Demo']);
    $payload = ['contact_name' => 'Juan Blariza', 'starts_at' => '2026-12-14T10:00:00-08:00'];
    $first = $this->postJson('/api/v1/internal/voice/bookings', $payload, [
        'Idempotency-Key' => '94579D5A-A414-4BCD-A0F5-10274D342F90',
    ])->assertCreated();

    $response = $this->postJson('/api/v1/internal/voice/bookings', $payload, [
        'Idempotency-Key' => '94579d5a-a414-4bcd-a0f5-10274d342f90',
    ]);

    $response->assertOk()->assertExactJson($first->json());
    $this->assertDatabaseCount('bookings', 1);
});

test('returns the stored outcome when replaying an unfinished or failed operation', function (BookingStatus $status) {
    $calendar = CalendarConnection::factory()->create(['name' => 'Aloware Demo']);
    $booking = Booking::factory()->for($calendar)->create([
        'contact_name' => 'Juan Blariza',
        'starts_at' => '2026-12-14 18:00:00',
        'ends_at' => '2026-12-14 18:30:00',
        'status' => $status,
        'idempotency_key' => '94579d5a-a414-4bcd-a0f5-10274d342f90',
    ]);
    $this->mock(SimulatedCalendarAdapter::class, function ($mock) {
        $mock->shouldNotReceive('createEvent');
    });

    $response = $this->postJson('/api/v1/internal/voice/bookings', [
        'contact_name' => 'Juan Blariza',
        'starts_at' => '2026-12-14T10:00:00-08:00',
    ], ['Idempotency-Key' => '94579d5a-a414-4bcd-a0f5-10274d342f90']);

    $response->assertOk()
        ->assertJsonPath('data.id', $booking->id)
        ->assertJsonPath('data.status', $status->value)
        ->assertJsonPath('data.event_id', null);
    $this->assertDatabaseCount('bookings', 1);
    expect($booking->fresh()->status)->toBe($status);
})->with([
    'pending' => [BookingStatus::Pending],
    'unknown' => [BookingStatus::Unknown],
    'failed' => [BookingStatus::Failed],
]);
