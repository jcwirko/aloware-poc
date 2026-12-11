<?php

namespace App\Http\Resources\V1;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class AvailabilityResource extends JsonResource
{
    /**
     * @return array{date: string, timezone: string, duration_minutes: int, slots: list<array{starts_at: string, ends_at: string}>}
     */
    public function toArray(Request $request): array
    {
        return [
            'date' => $this->resource['date'],
            'timezone' => $this->resource['timezone'],
            'duration_minutes' => $this->resource['duration_minutes'],
            'slots' => array_map(static fn (array $slot): array => [
                'starts_at' => $slot['starts_at'],
                'ends_at' => $slot['ends_at'],
            ], $this->resource['slots']),
        ];
    }
}
