<?php

namespace App\Http\Resources\V1;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class VoiceSessionResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'session_id' => $this->resource['session_id'],
            'room_name' => $this->resource['room_name'],
            'participant_identity' => $this->resource['participant_identity'],
            'server_url' => $this->resource['server_url'],
            'token' => $this->resource['token'],
            'expires_at' => $this->resource['expires_at'],
            'max_duration_seconds' => $this->resource['max_duration_seconds'],
        ];
    }
}
