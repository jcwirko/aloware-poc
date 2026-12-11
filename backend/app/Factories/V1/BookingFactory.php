<?php

namespace App\Factories\V1;

use App\Enums\BookingStatus;
use App\Models\Booking;
use App\Models\CalendarConnection;
use Carbon\CarbonImmutable;
use Illuminate\Container\Attributes\Config;

class BookingFactory
{
    public function __construct(#[Config('booking')] private readonly array $settings) {}

    /** @param array{contact_name: string, starts_at: string, idempotency_key: string, contact_email?: ?string} $data */
    public function make(CalendarConnection $calendar, array $data): Booking
    {
        $start = CarbonImmutable::parse($data['starts_at'])->utc();
        $booking = new Booking([
            'contact_name' => $data['contact_name'],
            'starts_at' => $start,
            'ends_at' => $start->addMinutes($this->settings['duration_minutes']),
        ]);
        $booking->calendar_connection_id = $calendar->getKey();
        $booking->contact_email = $data['contact_email'] ?? null;
        $booking->idempotency_key = strtolower($data['idempotency_key']);
        $booking->status = BookingStatus::Pending;

        return $booking;
    }
}
