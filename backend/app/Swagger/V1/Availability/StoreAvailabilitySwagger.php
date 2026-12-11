<?php

namespace App\Swagger\V1\Availability;

use Attribute;
use OpenApi\Attributes as OA;

#[Attribute(Attribute::TARGET_METHOD)]
class StoreAvailabilitySwagger extends OA\Post
{
    public function __construct()
    {
        parent::__construct(
            path: '/api/v1/internal/voice/availability',
            operationId: 'v1StoreAvailability',
            summary: 'Check appointment availability',
            description: 'Public POC endpoint. Returns future 30-minute slots, Monday through Friday from 9 AM to 6 PM Pacific Time. This request does not create a booking.',
            security: [],
            tags: ['Availability'],
            requestBody: new OA\RequestBody(
                required: true,
                content: new OA\JsonContent(
                    required: ['date'],
                    properties: [
                        new OA\Property(
                            property: 'date',
                            description: 'Calendar date in America/Los_Angeles, today or later.',
                            type: 'string',
                            format: 'date',
                            example: '2027-01-04',
                        ),
                    ],
                ),
            ),
            responses: [
                new OA\Response(
                    response: 200,
                    description: 'Available slots; the list is empty on non-working days or when no future slots are free.',
                    content: new OA\JsonContent(
                        properties: [
                            new OA\Property(
                                property: 'data',
                                properties: [
                                    new OA\Property(property: 'date', type: 'string', format: 'date', example: '2027-01-04'),
                                    new OA\Property(property: 'timezone', type: 'string', example: 'America/Los_Angeles'),
                                    new OA\Property(property: 'duration_minutes', type: 'integer', example: 30),
                                    new OA\Property(
                                        property: 'slots',
                                        type: 'array',
                                        items: new OA\Items(
                                            properties: [
                                                new OA\Property(property: 'starts_at', type: 'string', format: 'date-time', example: '2027-01-04T09:00:00-08:00'),
                                                new OA\Property(property: 'ends_at', type: 'string', format: 'date-time', example: '2027-01-04T09:30:00-08:00'),
                                            ],
                                            type: 'object',
                                        ),
                                    ),
                                ],
                                type: 'object',
                            ),
                        ],
                    ),
                ),
                new OA\Response(
                    response: 422,
                    description: 'Missing, invalid, or past calendar date.',
                    content: new OA\JsonContent(example: [
                        'message' => 'The date field is required.',
                        'errors' => ['date' => ['The date field is required.']],
                    ]),
                ),
                new OA\Response(
                    response: 404,
                    description: 'The configured demo calendar was not found. Run the calendar seeder.',
                    content: new OA\JsonContent(properties: [
                        new OA\Property(property: 'message', type: 'string'),
                    ]),
                ),
                new OA\Response(
                    response: 429,
                    description: 'More than 60 API requests from the same IP in one minute.',
                    content: new OA\JsonContent(properties: [
                        new OA\Property(property: 'message', type: 'string', example: 'Too Many Attempts.'),
                    ]),
                ),
            ],
        );
    }
}
