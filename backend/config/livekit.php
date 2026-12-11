<?php

$local = env('APP_ENV', 'production') === 'local';

return [
    'enabled' => env('VOICE_DEMO_ENABLED', $local),
    'server_url' => env('LIVEKIT_PUBLIC_URL', 'ws://127.0.0.1:7880'),
    'api_key' => env('LIVEKIT_API_KEY', $local ? 'devkey' : ''),
    'api_secret' => env('LIVEKIT_API_SECRET', $local ? 'secret' : ''),
    'agent_name' => 'aloware-receptionist',
    'token_ttl_seconds' => 300,
    'max_duration_seconds' => 180,
];
