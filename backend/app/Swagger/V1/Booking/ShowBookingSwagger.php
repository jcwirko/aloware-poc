<?php

namespace App\Swagger\V1\Booking;

use Attribute;
use OpenApi\Attributes as OA;

#[Attribute(Attribute::TARGET_METHOD)]
class ShowBookingSwagger extends OA\Get
{
    public function __construct()
    {
        parent::__construct(
            path: '/api/v1/internal/voice/bookings/{booking}',
            operationId: 'v1ShowBooking',
            summary: 'Check the stored status of a booking',
            description: 'Public POC endpoint. Returns a booking only from the server-selected demo calendar. This read-only request does not retry creation, reconcile an uncertain outcome, or contact Google Calendar. It never exposes contact details or the idempotency key. If a creation response was lost before receiving an ID, replay the POST with its original Idempotency-Key first.',
            security: [],
            tags: ['Booking'],
            parameters: [
                new OA\Parameter(
                    name: 'booking',
                    in: 'path',
                    required: true,
                    description: 'Booking ID returned by the creation endpoint.',
                    schema: new OA\Schema(type: 'integer', format: 'int64', minimum: 1, maximum: 9223372036854775807),
                    example: 2,
                ),
            ],
            responses: [
                new OA\Response(
                    response: 200,
                    description: 'Current stored outcome. An uncertain or pending state is not a confirmation.',
                    content: new OA\JsonContent(properties: [
                        new OA\Property(property: 'data', type: 'object', properties: [
                            new OA\Property(property: 'id', type: 'integer', example: 2),
                            new OA\Property(property: 'status', type: 'string', enum: ['pending', 'confirmed', 'failed', 'unknown'], example: 'confirmed'),
                            new OA\Property(property: 'starts_at', type: 'string', format: 'date-time', example: '2027-01-04T10:00:00-08:00'),
                            new OA\Property(property: 'ends_at', type: 'string', format: 'date-time', example: '2027-01-04T10:30:00-08:00'),
                            new OA\Property(property: 'timezone', type: 'string', example: 'America/Los_Angeles'),
                            new OA\Property(property: 'event_id', type: 'string', nullable: true, example: 'simulated-2'),
                        ]),
                    ]),
                ),
                new OA\Response(
                    response: 404,
                    description: 'The ID is invalid, the configured calendar is missing, or no booking with this ID exists in that calendar.',
                    content: new OA\JsonContent(properties: [new OA\Property(property: 'message', type: 'string')]),
                ),
                new OA\Response(
                    response: 429,
                    description: 'More than 60 API requests from the same IP in one minute.',
                    content: new OA\JsonContent(properties: [new OA\Property(property: 'message', type: 'string', example: 'Too Many Attempts.')]),
                ),
            ],
        );
    }
}
