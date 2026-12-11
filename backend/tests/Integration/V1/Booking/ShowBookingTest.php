<?php

use App\Adapters\V1\SimulatedCalendarAdapter;
use App\Enums\BookingStatus;
use App\Models\Booking;
use App\Models\CalendarConnection;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-11T18:00:00Z'));
});

test('returns the current booking outcome publicly without changing it or exposing contact details', function (BookingStatus $status) {
    $calendar = CalendarConnection::factory()->create(['name' => 'Aloware Demo']);
    $booking = Booking::factory()->for($calendar)->create([
        'contact_name' => 'Private Contact',
        'contact_email' => 'private@example.com',
        'reason' => 'Private reason for appointment',
        'starts_at' => '2026-12-14 18:00:00',
        'ends_at' => '2026-12-14 18:30:00',
        'status' => $status,
        'event_id' => 'simulated-existing-event',
    ]);
    $stored = $booking->getRawOriginal();
    $this->mock(SimulatedCalendarAdapter::class, function ($mock) {
        $mock->shouldNotReceive('createEvent');
    });
    Http::preventStrayRequests();
    Mail::fake();
    Queue::fake();

    $response = $this->getJson('/api/v1/internal/voice/bookings/'.$booking->id);

    $response->assertOk()->assertExactJson([
        'data' => [
            'id' => $booking->id,
            'status' => $status->value,
            'starts_at' => '2026-12-14T10:00:00-08:00',
            'ends_at' => '2026-12-14T10:30:00-08:00',
            'timezone' => 'America/Los_Angeles',
            'event_id' => 'simulated-existing-event',
        ],
    ]);
    expect($booking->fresh()->getRawOriginal())->toBe($stored);
    $this->assertDatabaseCount('bookings', 1);
    Mail::assertNothingSent();
    Queue::assertNothingPushed();
})->with([
    'pending' => [BookingStatus::Pending],
    'confirmed' => [BookingStatus::Confirmed],
    'failed' => [BookingStatus::Failed],
    'unknown' => [BookingStatus::Unknown],
]);

test('returns a null event identifier for a booking without an external event', function () {
    $calendar = CalendarConnection::factory()->create(['name' => 'Aloware Demo']);
    $booking = Booking::factory()->for($calendar)->create(['event_id' => null]);

    $response = $this->getJson('/api/v1/internal/voice/bookings/'.$booking->id);

    $response->assertOk()->assertJsonPath('data.event_id', null);
});

test('uses Pacific daylight saving time when returning summer appointments', function () {
    $calendar = CalendarConnection::factory()->create(['name' => 'Aloware Demo']);
    $booking = Booking::factory()->for($calendar)->create([
        'starts_at' => '2027-07-05 17:00:00',
        'ends_at' => '2027-07-05 17:30:00',
    ]);

    $response = $this->getJson('/api/v1/internal/voice/bookings/'.$booking->id);

    $response->assertOk()
        ->assertJsonPath('data.starts_at', '2027-07-05T10:00:00-07:00')
        ->assertJsonPath('data.ends_at', '2027-07-05T10:30:00-07:00')
        ->assertJsonPath('data.timezone', 'America/Los_Angeles');
});

test('returns 404 for an unknown booking identifier', function () {
    CalendarConnection::factory()->create(['name' => 'Aloware Demo']);

    $response = $this->getJson('/api/v1/internal/voice/bookings/999999');

    $response->assertNotFound();
    $this->assertDatabaseCount('bookings', 0);
});

test('returns 404 for a nonnumeric booking identifier', function (string $identifier) {
    $response = $this->getJson('/api/v1/internal/voice/bookings/'.$identifier);

    $response->assertNotFound();
})->with([
    'letters' => ['invalid'],
    'decimal' => ['1.5'],
    'negative' => ['-1'],
]);

test('returns 404 for an identifier outside the database integer range', function (string $identifier) {
    CalendarConnection::factory()->create(['name' => 'Aloware Demo']);

    $response = $this->getJson('/api/v1/internal/voice/bookings/'.$identifier);

    $response->assertNotFound();
    $this->assertDatabaseCount('bookings', 0);
})->with(['9223372036854775808', str_repeat('9', 100)]);

test('returns 404 for a booking from another calendar even with client overrides', function () {
    CalendarConnection::factory()->create(['name' => 'Aloware Demo']);
    $other = CalendarConnection::factory()->create();
    $booking = Booking::factory()->for($other)->create();
    $stored = $booking->getRawOriginal();

    $response = $this->getJson('/api/v1/internal/voice/bookings/'.$booking->id.'?calendar_connection_id='.$other->id);

    $response->assertNotFound();
    expect($booking->fresh()->getRawOriginal())->toBe($stored);
    $this->assertDatabaseCount('bookings', 1);
});

test('uses the earliest calendar when configured calendar names are duplicated', function () {
    $calendar = CalendarConnection::factory()->create(['name' => 'Aloware Demo']);
    $duplicate = CalendarConnection::factory()->create(['name' => 'Aloware Demo']);
    $visible = Booking::factory()->for($calendar)->create();
    $hidden = Booking::factory()->for($duplicate)->create();

    $this->getJson('/api/v1/internal/voice/bookings/'.$visible->id)
        ->assertOk()->assertJsonPath('data.id', $visible->id);
    $this->getJson('/api/v1/internal/voice/bookings/'.$hidden->id)->assertNotFound();

    $this->assertDatabaseCount('bookings', 2);
});

test('returns 404 when the configured calendar is missing', function () {
    $booking = Booking::factory()->create();

    $response = $this->getJson('/api/v1/internal/voice/bookings/'.$booking->id);

    $response->assertNotFound();
    $this->assertDatabaseCount('bookings', 1);
});
