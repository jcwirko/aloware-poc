<?php

test('shows the public English voice demo controls and transcript without credentials or tokens', function () {
    $this->withoutVite();
    config(['livekit.api_key' => 'testkey', 'livekit.api_secret' => str_repeat('a', 32)]);

    $response = $this->get('/voice');

    $response->assertOk()
        ->assertSee('Start conversation')
        ->assertSee('End conversation')
        ->assertSee('Mute microphone')
        ->assertSee('Transcript');
    expect($response->getContent())->not->toContain('testkey');
    expect($response->getContent())->not->toContain(str_repeat('a', 32));
    expect($response->getContent())->not->toContain('eyJhbGci');
    $this->assertDatabaseCount('sessions', 0);
});
