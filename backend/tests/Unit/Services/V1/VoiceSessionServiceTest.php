<?php

use App\Factories\V1\LiveKitTokenFactory;
use App\Services\V1\VoiceSessionService;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\ServiceUnavailableHttpException;

function voiceSessionUnitSettings(): array
{
    return [
        'enabled' => true,
        'server_url' => 'ws://127.0.0.1:7880',
        'api_key' => 'devkey',
        'api_secret' => str_repeat('s', 32),
        'token_ttl_seconds' => 300,
        'max_duration_seconds' => 180,
        'agent_name' => 'aloware-receptionist',
    ];
}

test('creates a unique demo room and returns only public session credentials', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-11T18:00:00Z'));
    $factory = Mockery::mock(LiveKitTokenFactory::class);
    $signedRoom = null;
    $signedIdentity = null;
    $factory->shouldReceive('make')->once()->withArgs(function (string $room, string $identity, CarbonImmutable $expiresAt) use (&$signedRoom, &$signedIdentity): bool {
        $signedRoom = $room;
        $signedIdentity = $identity;

        return $expiresAt->equalTo(CarbonImmutable::parse('2026-12-11T18:05:00Z'));
    })->andReturn('signed-token');

    $result = (new VoiceSessionService($factory, voiceSessionUnitSettings()))->create();

    expect($result)->toHaveCount(7)->toHaveKeys([
        'session_id', 'room_name', 'participant_identity', 'server_url', 'token', 'expires_at', 'max_duration_seconds',
    ]);
    expect(Str::isUuid($result['session_id']))->toBeTrue();
    expect($result['room_name'])->toBe('demo-'.$result['session_id'])->toBe($signedRoom);
    expect($result['participant_identity'])->toBe('visitor-'.$result['session_id'])->toBe($signedIdentity);
    expect($result['server_url'])->toBe('ws://127.0.0.1:7880');
    expect($result['token'])->toBe('signed-token');
    expect(CarbonImmutable::parse($result['expires_at'])->toIso8601String())->toBe('2026-12-11T18:05:00+00:00');
    expect($result['max_duration_seconds'])->toBe(180);
});

test('rejects an unavailable or unsafe voice configuration before signing a token', function (string $key, mixed $value) {
    $settings = voiceSessionUnitSettings();
    $settings[$key] = $value;
    $factory = Mockery::mock(LiveKitTokenFactory::class);
    $factory->shouldNotReceive('make');

    expect(fn () => (new VoiceSessionService($factory, $settings))->create())
        ->toThrow(ServiceUnavailableHttpException::class);
})->with([
    'disabled demo' => ['enabled', false],
    'missing server URL' => ['server_url', ''],
    'missing API key' => ['api_key', ''],
    'missing API secret' => ['api_secret', ''],
    'zero token lifetime' => ['token_ttl_seconds', 0],
    'negative token lifetime' => ['token_ttl_seconds', -1],
    'excessive token lifetime' => ['token_ttl_seconds', 601],
    'zero session duration' => ['max_duration_seconds', 0],
    'negative session duration' => ['max_duration_seconds', -1],
    'excessive session duration' => ['max_duration_seconds', 601],
]);

test('accepts the maximum bounded token lifetime and session duration', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-11T18:00:00Z'));
    $settings = voiceSessionUnitSettings();
    $settings['token_ttl_seconds'] = 600;
    $settings['max_duration_seconds'] = 600;
    $factory = Mockery::mock(LiveKitTokenFactory::class);
    $factory->shouldReceive('make')->once()->with(
        Mockery::type('string'),
        Mockery::type('string'),
        Mockery::on(fn (CarbonImmutable $expiresAt): bool => $expiresAt->equalTo(CarbonImmutable::parse('2026-12-11T18:10:00Z'))),
    )->andReturn('signed-token');

    $result = (new VoiceSessionService($factory, $settings))->create();

    expect($result['max_duration_seconds'])->toBe(600);
    expect(CarbonImmutable::parse($result['expires_at'])->toIso8601String())->toBe('2026-12-11T18:10:00+00:00');
});
