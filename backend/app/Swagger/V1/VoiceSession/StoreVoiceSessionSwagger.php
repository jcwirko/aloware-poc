<?php

namespace App\Swagger\V1\VoiceSession;

use Attribute;
use OpenApi\Attributes as OA;

#[Attribute(Attribute::TARGET_METHOD)]
class StoreVoiceSessionSwagger extends OA\Post
{
    public function __construct()
    {
        parent::__construct(
            path: '/api/v1/demo/sessions',
            operationId: 'v1StoreVoiceSession',
            summary: 'Create temporary access to a voice demo room',
            description: 'Public local POC endpoint. No body is required. The server chooses a unique room, participant identity, agent, and duration. Returns a five-minute room-scoped microphone token with explicit agent dispatch. Does not persist a session or call the model. Provider keys and the LiveKit signing secret remain server-side. The browser starts the actual conversation when it joins.',
            security: [],
            tags: ['VoiceSession'],
            responses: [
                new OA\Response(
                    response: 201,
                    description: 'Temporary room credentials. Do not log or cache this response.',
                    content: new OA\JsonContent(properties: [
                        new OA\Property(property: 'data', type: 'object', properties: [
                            new OA\Property(property: 'session_id', type: 'string', format: 'uuid'),
                            new OA\Property(property: 'room_name', type: 'string', example: 'demo-06f70c68-f8f7-4f9a-9e57-40ca69bf5770'),
                            new OA\Property(property: 'participant_identity', type: 'string', example: 'visitor-06f70c68-f8f7-4f9a-9e57-40ca69bf5770'),
                            new OA\Property(property: 'server_url', type: 'string', example: 'ws://127.0.0.1:7880'),
                            new OA\Property(property: 'token', type: 'string', description: 'Signed short-lived participant JWT.'),
                            new OA\Property(property: 'expires_at', type: 'string', format: 'date-time'),
                            new OA\Property(property: 'max_duration_seconds', type: 'integer', example: 180),
                        ]),
                    ]),
                ),
                new OA\Response(response: 503, description: 'The voice demo is disabled or its configuration is incomplete.', content: new OA\JsonContent(properties: [new OA\Property(property: 'message', type: 'string', example: 'The voice demo is not configured.')])),
                new OA\Response(response: 429, description: 'More than 60 API requests from the same IP in one minute.', content: new OA\JsonContent(properties: [new OA\Property(property: 'message', type: 'string', example: 'Too Many Attempts.')])),
            ],
        );
    }
}
