<?php

namespace App\Repositories\V1;

use App\Enums\BookingStatus;
use App\Models\Booking;
use App\Models\CalendarConnection;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;

class BookingRepository
{
    public function __construct(private readonly Booking $booking) {}

    public function findById(CalendarConnection $calendar, string $id): Booking
    {
        return $this->booking->newQuery()
            ->where('calendar_connection_id', $calendar->getKey())
            ->whereKey($id)
            ->firstOrFail();
    }

    public function findByKey(CalendarConnection $calendar, string $key): ?Booking
    {
        return $this->booking->newQuery()
            ->where('calendar_connection_id', $calendar->getKey())
            ->where('idempotency_key', $key)
            ->first();
    }

    public function save(Booking $booking): Booking
    {
        $booking->save();

        return $booking;
    }

    /**
     * @return Collection<int, Booking>
     */
    public function blockingBetween(CalendarConnection $calendar, CarbonImmutable $start, CarbonImmutable $end): Collection
    {
        return $this->booking->newQuery()
            ->where('calendar_connection_id', $calendar->getKey())
            ->whereIn('status', [
                BookingStatus::Pending->value,
                BookingStatus::Confirmed->value,
                BookingStatus::Unknown->value,
            ])
            ->where('starts_at', '<', $end)
            ->where('ends_at', '>', $start)
            ->get(['starts_at', 'ends_at']);
    }
}
