<?php

namespace App\Http\Controllers\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\V1\VoiceSessionResource;
use App\Services\V1\VoiceSessionService;
use App\Swagger\V1\VoiceSession\StoreVoiceSessionSwagger;
use Illuminate\Http\JsonResponse;

class VoiceSessionController extends Controller
{
    public function __construct(private readonly VoiceSessionService $sessions) {}

    #[StoreVoiceSessionSwagger]
    public function store(): JsonResponse
    {
        return VoiceSessionResource::make($this->sessions->create())
            ->response()
            ->setStatusCode(201)
            ->header('Cache-Control', 'no-store, private');
    }
}
