<?php

namespace App\Services\V1;

use App\Adapters\V1\SimulatedCalendarAdapter;
use App\Enums\BookingStatus;
use App\Factories\V1\BookingFactory;
use App\Models\Booking;
use App\Models\CalendarConnection;
use App\Repositories\V1\BookingRepository;
use App\Repositories\V1\CalendarConnectionRepository;
use Carbon\CarbonImmutable;
use Illuminate\Container\Attributes\Config;
use LogicException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

class BookingService
{
    public function __construct(
        private readonly CalendarConnectionRepository $calendars,
        private readonly BookingRepository $bookings,
        private readonly BookingFactory $factory,
        private readonly SimulatedCalendarAdapter $calendar,
        #[Config('booking')] private readonly array $settings,
    ) {}

    /** @param array{contact_name: string, starts_at: string, idempotency_key: string, contact_email?: ?string} $data */
    public function create(array $data): Booking
    {
        return $this->calendars->withLock($this->settings['calendar_name'], function (CalendarConnection $calendar) use ($data): Booking {
            $booking = $this->factory->make($calendar, $data);
            $existing = $this->bookings->findByKey($calendar, $booking->idempotency_key);

            if ($existing !== null) {
                if ($existing->contact_name !== $booking->contact_name
                    || $existing->contact_email !== $booking->contact_email
                    || ! $existing->starts_at->equalTo($booking->starts_at)
                    || ! $existing->ends_at->equalTo($booking->ends_at)) {
                    throw new ConflictHttpException('The idempotency key was already used with different booking details.');
                }

                return $existing;
            }

            if ($booking->starts_at->lessThanOrEqualTo(CarbonImmutable::now('UTC'))) {
                throw new ConflictHttpException('The requested slot is no longer available.');
            }

            if ($this->bookings->blockingBetween($calendar, $booking->starts_at, $booking->ends_at)->isNotEmpty()) {
                throw new ConflictHttpException('The requested slot is no longer available.');
            }

            if ($calendar->provider !== 'fake') {
                throw new LogicException('Only the simulated calendar provider is supported.');
            }

            $booking = $this->bookings->save($booking);
            // The simulated provider has no network or external writes. A real
            // calendar integration must run outside this database transaction.
            $booking->event_id = $this->calendar->createEvent($booking);
            $booking->status = BookingStatus::Confirmed;

            return $this->bookings->save($booking);
        });
    }
}
