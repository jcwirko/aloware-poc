<?php

namespace App\Services\V1;

use App\Factories\V1\LiveKitTokenFactory;
use Carbon\CarbonImmutable;
use Illuminate\Container\Attributes\Config;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\ServiceUnavailableHttpException;

class VoiceSessionService
{
    public function __construct(
        private readonly LiveKitTokenFactory $tokens,
        #[Config('livekit')] private readonly array $settings,
    ) {}

    public function create(): array
    {
        if (! $this->settings['enabled']
            || empty($this->settings['server_url'])
            || empty($this->settings['api_key'])
            || empty($this->settings['api_secret'])
            || empty($this->settings['agent_name'])
            || $this->settings['token_ttl_seconds'] < 1 || $this->settings['token_ttl_seconds'] > 600
            || $this->settings['max_duration_seconds'] < 1 || $this->settings['max_duration_seconds'] > 600) {
            throw new ServiceUnavailableHttpException(null, 'The voice demo is not configured.');
        }

        $id = (string) Str::uuid();
        $room = 'demo-'.$id;
        $identity = 'visitor-'.$id;
        $expiresAt = CarbonImmutable::now('UTC')->addSeconds($this->settings['token_ttl_seconds']);

        return [
            'session_id' => $id,
            'room_name' => $room,
            'participant_identity' => $identity,
            'server_url' => $this->settings['server_url'],
            'token' => $this->tokens->make($room, $identity, $expiresAt),
            'expires_at' => $expiresAt->toIso8601String(),
            'max_duration_seconds' => $this->settings['max_duration_seconds'],
        ];
    }
}
