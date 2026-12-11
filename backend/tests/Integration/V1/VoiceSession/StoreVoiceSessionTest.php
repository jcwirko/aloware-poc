<?php

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Http;

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-11T18:00:00Z'));
    config(['livekit' => [
        'enabled' => true,
        'server_url' => 'ws://127.0.0.1:7880',
        'api_key' => 'testkey',
        'api_secret' => str_repeat('a', 32),
        'token_ttl_seconds' => 300,
        'max_duration_seconds' => 180,
        'agent_name' => 'aloware-receptionist',
    ]]);
});

test('creates a public voice session with a signed restricted room token', function () {
    Http::preventStrayRequests();

    $response = $this->postJson('/api/v1/demo/sessions');

    $response->assertCreated()->assertExactJsonStructure([
        'data' => ['session_id', 'room_name', 'participant_identity', 'server_url', 'token', 'expires_at', 'max_duration_seconds'],
    ]);
    $data = $response->json('data');
    expect($data['session_id'])->toBeUuid();
    expect($data['room_name'])->toBe('demo-'.$data['session_id']);
    expect($data['participant_identity'])->toBe('visitor-'.$data['session_id']);
    expect($data['server_url'])->toBe('ws://127.0.0.1:7880');
    expect($data['max_duration_seconds'])->toBe(180);
    expect(CarbonImmutable::parse($data['expires_at'])->utc()->toIso8601String())->toBe('2026-12-11T18:05:00+00:00');

    $segments = explode('.', $data['token']);
    expect($segments)->toHaveCount(3);
    $header = json_decode(base64_decode(strtr($segments[0], '-_', '+/')), true, flags: JSON_THROW_ON_ERROR);
    $claims = json_decode(base64_decode(strtr($segments[1], '-_', '+/')), true, flags: JSON_THROW_ON_ERROR);
    $signature = rtrim(strtr(base64_encode(hash_hmac('sha256', $segments[0].'.'.$segments[1], str_repeat('a', 32), true)), '+/', '-_'), '=');
    expect($header['alg'])->toBe('HS256');
    expect($segments[2])->toBe($signature);
    expect($claims['iss'])->toBe('testkey');
    expect($claims['sub'])->toBe($data['participant_identity']);
    expect($claims['exp'])->toBe(1797012300);
    expect($claims['video']['room'])->toBe($data['room_name']);
    expect($claims['video']['roomJoin'])->toBeTrue();
    expect($claims['video']['canPublishSources'])->toBe(['microphone']);
    expect($claims['video']['canPublishData'])->toBeFalse();
    expect($claims['video']['roomAdmin'] ?? false)->toBeFalse();
    expect($claims['video']['roomCreate'] ?? false)->toBeFalse();
    expect($claims['video']['roomList'] ?? false)->toBeFalse();
    expect($claims['video']['roomRecord'] ?? false)->toBeFalse();
    expect($claims['roomConfig']['agents'][0]['agentName'])->toBe('aloware-receptionist');
    expect(json_decode($claims['roomConfig']['agents'][0]['metadata'], true, flags: JSON_THROW_ON_ERROR))->toBe([
        'mode' => 'voice',
        'max_duration_seconds' => 180,
    ]);
    $this->assertDatabaseCount('users', 0);
    $this->assertDatabaseCount('bookings', 0);
    $this->assertDatabaseCount('sessions', 0);
});

test('issues unique rooms and participant identities for each session request', function () {
    $first = $this->postJson('/api/v1/demo/sessions')->assertCreated()->json('data');

    $second = $this->postJson('/api/v1/demo/sessions')->assertCreated()->json('data');

    expect($second['session_id'])->not->toBe($first['session_id']);
    expect($second['room_name'])->not->toBe($first['room_name']);
    expect($second['participant_identity'])->not->toBe($first['participant_identity']);
    expect($second['token'])->not->toBe($first['token']);
});

test('ignores client overrides of the room identity credentials and agent', function () {
    $response = $this->postJson('/api/v1/demo/sessions', [
        'room_name' => 'attacker-room',
        'participant_identity' => 'attacker-identity',
        'server_url' => 'wss://attacker.example',
        'agent_name' => 'attacker-agent',
        'api_key' => 'attacker-key',
        'api_secret' => 'attacker-secret',
        'token_ttl_seconds' => 86400,
        'max_duration_seconds' => 86400,
    ]);

    $response->assertCreated()
        ->assertJsonPath('data.server_url', 'ws://127.0.0.1:7880')
        ->assertJsonPath('data.max_duration_seconds', 180);
    $data = $response->json('data');
    $claims = json_decode(base64_decode(strtr(explode('.', $data['token'])[1], '-_', '+/')), true, flags: JSON_THROW_ON_ERROR);
    expect($data['room_name'])->toBe('demo-'.$data['session_id']);
    expect($data['participant_identity'])->toBe('visitor-'.$data['session_id']);
    expect($claims['iss'])->toBe('testkey');
    expect($claims['video']['room'])->toBe($data['room_name']);
    expect($claims['roomConfig']['agents'][0]['agentName'])->toBe('aloware-receptionist');
    expect($claims['exp'])->toBe(1797012300);
});

test('returns a sanitized 503 when voice sessions are disabled or configuration is missing', function (string $key, mixed $value) {
    config(['app.debug' => false, 'livekit.'.$key => $value]);

    $response = $this->postJson('/api/v1/demo/sessions');

    $response->assertServiceUnavailable()->assertJsonStructure(['message']);
    expect($response->json())->not->toHaveKey('exception');
    expect($response->getContent())->not->toContain(str_repeat('a', 32));
    expect($response->getContent())->not->toContain('testkey');
    expect($response->json())->not->toHaveKey('token');
    $this->assertDatabaseCount('sessions', 0);
})->with([
    'disabled' => ['enabled', false],
    'missing server URL' => ['server_url', null],
    'empty API key' => ['api_key', ''],
    'missing API secret' => ['api_secret', null],
    'missing agent name' => ['agent_name', ''],
]);

test('returns 429 after sixty session requests from the same IP in one minute', function () {
    config(['livekit.enabled' => false]);
    for ($attempt = 0; $attempt < 60; $attempt++) {
        $this->postJson('/api/v1/demo/sessions')->assertServiceUnavailable();
    }

    $response = $this->postJson('/api/v1/demo/sessions');

    $response->assertTooManyRequests()->assertHeader('Retry-After');
});
