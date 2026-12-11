<?php

namespace App\Swagger;

use OpenApi\Attributes as OA;

#[OA\OpenApi(security: [])]
#[OA\Info(
    version: '1.0.0',
    title: 'Aloware Voice Agent API',
    description: 'API for checking calendar availability and managing demo bookings.',
)]
#[OA\Server(url: '/', description: 'Current application server')]
final class OpenApi {}
