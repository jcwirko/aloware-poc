<?php

namespace Database\Factories;

use App\Enums\BookingStatus;
use App\Models\Booking;
use App\Models\CalendarConnection;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Booking>
 */
class BookingFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'calendar_connection_id' => CalendarConnection::factory(),
            'contact_name' => fake()->name(),
            'contact_email' => fake()->safeEmail(),
            'reason' => null,
            'starts_at' => CarbonImmutable::instance(fake()->dateTimeBetween('+1 day', '+1 month', 'UTC')),
            'ends_at' => fn (array $attributes) => CarbonImmutable::parse($attributes['starts_at'])->addMinutes(30),
            'status' => BookingStatus::Pending,
            'idempotency_key' => fake()->uuid(),
        ];
    }
}
