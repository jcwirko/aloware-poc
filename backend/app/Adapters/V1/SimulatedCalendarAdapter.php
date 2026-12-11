<?php

namespace App\Adapters\V1;

use App\Models\Booking;

class SimulatedCalendarAdapter
{
    public function createEvent(Booking $booking): string
    {
        // No external side effect: a stable ID represents the simulated event.
        return 'simulated-'.$booking->getKey();
    }
}
