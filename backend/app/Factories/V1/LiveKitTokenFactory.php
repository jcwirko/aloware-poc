<?php

namespace App\Factories\V1;

use Carbon\CarbonImmutable;
use Illuminate\Container\Attributes\Config;

class LiveKitTokenFactory
{
    public function __construct(#[Config('livekit')] private readonly array $settings) {}

    public function make(string $room, string $identity, CarbonImmutable $expiresAt): string
    {
        // LiveKit participant tokens use standard HS256 JWTs. All claims here
        // are server-selected; the browser cannot select a room or agent.
        $header = $this->encode(['alg' => 'HS256', 'typ' => 'JWT']);
        $payload = $this->encode([
            'iss' => $this->settings['api_key'],
            'sub' => $identity,
            'nbf' => CarbonImmutable::now('UTC')->getTimestamp(),
            'exp' => $expiresAt->getTimestamp(),
            'video' => [
                'room' => $room,
                'roomJoin' => true,
                'canPublish' => true,
                'canSubscribe' => true,
                'canPublishData' => false,
                'canPublishSources' => ['microphone'],
            ],
            'roomConfig' => [
                'maxParticipants' => 2,
                'emptyTimeout' => 30,
                'departureTimeout' => 10,
                'agents' => [[
                    'agentName' => $this->settings['agent_name'],
                    'metadata' => json_encode([
                        'mode' => 'voice',
                        'max_duration_seconds' => $this->settings['max_duration_seconds'],
                    ], JSON_THROW_ON_ERROR),
                ]],
            ],
        ]);
        $signature = hash_hmac('sha256', $header.'.'.$payload, $this->settings['api_secret'], true);

        return $header.'.'.$payload.'.'.$this->base64Url($signature);
    }

    private function encode(array $value): string
    {
        return $this->base64Url(json_encode($value, JSON_THROW_ON_ERROR));
    }

    private function base64Url(string $value): string
    {
        return rtrim(strtr(base64_encode($value), '+/', '-_'), '=');
    }
}
