<?php

use App\Factories\V1\LiveKitTokenFactory;
use Carbon\CarbonImmutable;

function liveKitTokenUnitSettings(): array
{
    return [
        'api_key' => 'devkey',
        'api_secret' => str_repeat('s', 32),
        'agent_name' => 'aloware-receptionist',
        'max_duration_seconds' => 180,
    ];
}

test('signs a short lived room restricted participant token with HS256', function () {
    $now = CarbonImmutable::parse('2026-12-11T18:00:00Z');
    $this->travelTo($now);
    $settings = liveKitTokenUnitSettings();
    $expiresAt = CarbonImmutable::parse('2026-12-11T18:05:00Z');

    $token = (new LiveKitTokenFactory($settings))->make('demo-session', 'visitor-session', $expiresAt);

    $segments = explode('.', $token);
    expect($segments)->toHaveCount(3);
    [$header, $payload, $signature] = $segments;
    $decodedHeader = json_decode(base64_decode(strtr($header, '-_', '+/')), true, flags: JSON_THROW_ON_ERROR);
    $claims = json_decode(base64_decode(strtr($payload, '-_', '+/')), true, flags: JSON_THROW_ON_ERROR);
    expect($decodedHeader)->toEqual(['alg' => 'HS256', 'typ' => 'JWT']);
    expect($claims['iss'])->toBe('devkey');
    expect($claims['sub'])->toBe('visitor-session');
    expect($claims['nbf'])->toBe($now->getTimestamp());
    expect($claims['exp'])->toBe($expiresAt->getTimestamp());
    expect($claims['video'])->toEqual([
        'room' => 'demo-session',
        'roomJoin' => true,
        'canPublish' => true,
        'canSubscribe' => true,
        'canPublishData' => false,
        'canPublishSources' => ['microphone'],
    ]);
    $expectedSignature = rtrim(strtr(base64_encode(hash_hmac('sha256', $header.'.'.$payload, $settings['api_secret'], true)), '+/', '-_'), '=');
    expect($signature)->toBe($expectedSignature);
    expect($token)->not->toContain('=');
    expect($claims)->not->toHaveKey('api_secret');
});

test('dispatches only the configured voice agent into a bounded demo room', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-11T18:00:00Z'));
    $settings = liveKitTokenUnitSettings();

    $token = (new LiveKitTokenFactory($settings))->make('demo-session', 'visitor-session', CarbonImmutable::parse('2026-12-11T18:05:00Z'));

    $payload = explode('.', $token)[1];
    $claims = json_decode(base64_decode(strtr($payload, '-_', '+/')), true, flags: JSON_THROW_ON_ERROR);
    expect($claims['roomConfig']['agents'])->toHaveCount(1);
    expect($claims['roomConfig']['agents'][0]['agentName'])->toBe('aloware-receptionist');
    expect(json_decode($claims['roomConfig']['agents'][0]['metadata'], true, flags: JSON_THROW_ON_ERROR))->toEqual([
        'mode' => 'voice',
        'max_duration_seconds' => 180,
    ]);
    expect($claims['roomConfig']['maxParticipants'])->toBe(2);
    expect($claims['roomConfig']['emptyTimeout'])->toBe(30);
    expect($claims['roomConfig']['departureTimeout'])->toBe(10);
});
