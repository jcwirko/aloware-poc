<?php

namespace App\Rules\V1;

use App\Repositories\V1\BookingRepository;
use App\Repositories\V1\CalendarConnectionRepository;
use Carbon\CarbonImmutable;
use Closure;
use DateTimeImmutable;
use Illuminate\Container\Attributes\Config;
use Illuminate\Contracts\Validation\DataAwareRule;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Database\Eloquent\ModelNotFoundException;

class BookableStart implements DataAwareRule, ValidationRule
{
    private array $data = [];

    public function __construct(
        private readonly BookingRepository $bookings,
        private readonly CalendarConnectionRepository $calendars,
        #[Config('booking')] private readonly array $settings,
    ) {}

    public function setData(array $data): static
    {
        $this->data = $data;

        return $this;
    }

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value) || ! preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}(?:Z|[+-](?:0\d|1[0-4]):[0-5]\d)$/', $value)) {
            $fail('The starts_at field must be an ISO 8601 timestamp with an explicit UTC offset.');

            return;
        }

        $parsed = DateTimeImmutable::createFromFormat('!Y-m-d\TH:i:sP', $value);
        if ($parsed === false || DateTimeImmutable::getLastErrors() !== false) {
            $fail('The starts_at field must be a valid date and time.');

            return;
        }

        $start = CarbonImmutable::instance($parsed)->setTimezone($this->settings['timezone']);
        $opening = $start->setTimeFromTimeString($this->settings['opening_time']);
        $closing = $start->setTimeFromTimeString($this->settings['closing_time']);
        $duration = $this->settings['duration_minutes'];

        if ($duration <= 0
            || ! in_array($start->dayOfWeekIso, $this->settings['working_days'], true)
            || $start->lessThan($opening) || $start->addMinutes($duration)->greaterThan($closing)
            || ((int) $opening->diffInSeconds($start)) % ($duration * 60) !== 0) {
            $fail('The starts_at field must match an available slot in the configured working schedule.');

            return;
        }

        // Replays must remain possible after the appointment starts. The
        // service compares the complete payload under the calendar lock.
        if ($start->lessThanOrEqualTo(CarbonImmutable::now('UTC'))) {
            $key = $this->data['idempotency_key'] ?? null;
            if (! is_string($key)) {
                $fail('The starts_at field must be in the future.');

                return;
            }

            try {
                $calendar = $this->calendars->findByName($this->settings['calendar_name']);
            } catch (ModelNotFoundException) {
                // With no calendar there cannot be an existing operation to replay.
                $fail('The starts_at field must be in the future.');

                return;
            }

            if ($this->bookings->findByKey($calendar, strtolower($key)) === null) {
                $fail('The starts_at field must be in the future.');
            }
        }
    }
}
