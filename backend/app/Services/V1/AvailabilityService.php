<?php

namespace App\Services\V1;

use App\Models\Booking;
use App\Repositories\V1\BookingRepository;
use App\Repositories\V1\CalendarConnectionRepository;
use Carbon\CarbonImmutable;
use Illuminate\Container\Attributes\Config;
use LogicException;

class AvailabilityService
{
    /**
     * @param  array{calendar_name: string, timezone: string, working_days: list<int>, opening_time: string, closing_time: string, duration_minutes: int}  $settings
     */
    public function __construct(
        private readonly CalendarConnectionRepository $calendars,
        private readonly BookingRepository $bookings,
        #[Config('booking')] private readonly array $settings,
    ) {}

    /**
     * @return array{date: string, timezone: string, duration_minutes: int, slots: list<array{starts_at: string, ends_at: string}>}
     */
    public function forDate(string $date): array
    {
        $duration = $this->settings['duration_minutes'];

        if ($duration <= 0) {
            throw new LogicException('Meeting duration must be greater than zero.');
        }

        $calendar = $this->calendars->findByName($this->settings['calendar_name']);
        $timezone = $this->settings['timezone'];
        $day = CarbonImmutable::createFromFormat('!Y-m-d', $date, $timezone);
        $result = [
            'date' => $date,
            'timezone' => $timezone,
            'duration_minutes' => $duration,
            'slots' => [],
        ];

        if (! in_array($day->dayOfWeekIso, $this->settings['working_days'], true)) {
            return $result;
        }

        $opening = $day->setTimeFromTimeString($this->settings['opening_time']);
        $closing = $day->setTimeFromTimeString($this->settings['closing_time']);

        if ($closing->lessThanOrEqualTo($opening)) {
            throw new LogicException('Closing time must be after opening time.');
        }

        $bookings = $this->bookings->blockingBetween($calendar, $opening->utc(), $closing->utc());
        $now = CarbonImmutable::now($timezone);

        for ($start = $opening; $start->addMinutes($duration)->lessThanOrEqualTo($closing); $start = $start->addMinutes($duration)) {
            $end = $start->addMinutes($duration);

            if ($start->lessThanOrEqualTo($now)) {
                continue;
            }

            if ($bookings->contains(fn (Booking $booking): bool => $booking->starts_at->lessThan($end) && $booking->ends_at->greaterThan($start))) {
                continue;
            }

            $result['slots'][] = [
                'starts_at' => $start->toIso8601String(),
                'ends_at' => $end->toIso8601String(),
            ];
        }

        return $result;
    }
}
