<?php

namespace App\Swagger\V1\Booking;

use Attribute;
use OpenApi\Attributes as OA;

#[Attribute(Attribute::TARGET_METHOD)]
class StoreBookingSwagger extends OA\Post
{
    public function __construct()
    {
        parent::__construct(
            path: '/api/v1/internal/voice/bookings',
            operationId: 'v1StoreBooking',
            summary: 'Create a confirmed simulated booking',
            description: 'Public POC endpoint. Book a future 30-minute slot in the server-selected demo calendar, Monday through Friday, 09:00–18:00 America/Los_Angeles. Confirm the selection with the caller before submitting. Uses an in-process simulated calendar; no Google Calendar event is created. Reuse the same UUID for retries of the same operation, including after its start time; use a new UUID for a different booking. Equivalent timestamp offsets denote the same instant.',
            security: [],
            tags: ['Booking'],
            parameters: [
                new OA\Parameter(
                    name: 'Idempotency-Key',
                    in: 'header',
                    required: true,
                    description: 'Stable UUID for this logical booking operation. A body field cannot replace this header.',
                    schema: new OA\Schema(type: 'string', format: 'uuid'),
                    example: '94579d5a-a414-4bcd-a0f5-10274d342f90',
                ),
            ],
            requestBody: new OA\RequestBody(
                required: true,
                content: new OA\JsonContent(
                    required: ['contact_name', 'starts_at'],
                    properties: [
                        new OA\Property(property: 'contact_name', type: 'string', maxLength: 255, example: 'Juan Blariza'),
                        new OA\Property(property: 'contact_email', type: 'string', format: 'email', maxLength: 255, nullable: true, description: 'Optional. Not required to book.'),
                        new OA\Property(property: 'starts_at', type: 'string', format: 'date-time', description: 'ISO 8601 with seconds and an explicit UTC offset or Z. Must align with a configured slot.', example: '2027-01-04T10:00:00-08:00'),
                    ],
                ),
            ),
            responses: [
                $this->success(201, 'New booking confirmed by the simulated provider.'),
                $this->success(200, 'Existing operation replayed. Its current stored status is returned without creating another event.'),
                new OA\Response(response: 409, description: 'The key was reused with different details, the slot is occupied, or it started while waiting for the lock.', content: new OA\JsonContent(properties: [new OA\Property(property: 'message', type: 'string')])),
                new OA\Response(response: 422, description: 'Invalid name, optional email, timestamp, schedule, past start for a new operation, or missing/invalid UUID header.', content: new OA\JsonContent(example: [
                    'message' => 'The idempotency key field is required.',
                    'errors' => ['idempotency_key' => ['The idempotency key field is required.']],
                ])),
                new OA\Response(response: 404, description: 'The configured demo calendar does not exist. Run the calendar seeder.', content: new OA\JsonContent(properties: [new OA\Property(property: 'message', type: 'string')])),
                new OA\Response(response: 429, description: 'More than 60 API requests from the same IP in one minute.', content: new OA\JsonContent(properties: [new OA\Property(property: 'message', type: 'string', example: 'Too Many Attempts.')])),
                new OA\Response(response: 500, description: 'Persistence or simulation failed. No simulated booking is committed; retry with the same key.'),
            ],
        );
    }

    private function success(int $status, string $description): OA\Response
    {
        return new OA\Response(
            response: $status,
            description: $description,
            content: new OA\JsonContent(properties: [
                new OA\Property(property: 'data', type: 'object', properties: [
                    new OA\Property(property: 'id', type: 'integer', example: 1),
                    new OA\Property(property: 'status', type: 'string', enum: ['pending', 'confirmed', 'failed', 'unknown'], example: 'confirmed'),
                    new OA\Property(property: 'starts_at', type: 'string', format: 'date-time', example: '2027-01-04T10:00:00-08:00'),
                    new OA\Property(property: 'ends_at', type: 'string', format: 'date-time', example: '2027-01-04T10:30:00-08:00'),
                    new OA\Property(property: 'timezone', type: 'string', example: 'America/Los_Angeles'),
                    new OA\Property(property: 'event_id', type: 'string', nullable: true, example: 'simulated-1'),
                ]),
            ]),
        );
    }
}
