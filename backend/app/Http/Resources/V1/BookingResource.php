<?php

namespace App\Http\Resources\V1;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class BookingResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->resource->getKey(),
            'status' => $this->resource->status->value,
            'starts_at' => $this->resource->starts_at->setTimezone(config('booking.timezone'))->toIso8601String(),
            'ends_at' => $this->resource->ends_at->setTimezone(config('booking.timezone'))->toIso8601String(),
            'timezone' => config('booking.timezone'),
            'event_id' => $this->resource->event_id,
        ];
    }

    public function withResponse(Request $request, JsonResponse $response): void
    {
        $response->setStatusCode($this->resource->wasRecentlyCreated ? 201 : 200);
    }
}
