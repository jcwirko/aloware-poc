<?php

namespace App\Http\Controllers\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\V1\StoreAvailabilityRequest;
use App\Http\Resources\V1\AvailabilityResource;
use App\Services\V1\AvailabilityService;
use App\Swagger\V1\Availability\StoreAvailabilitySwagger;

class AvailabilityController extends Controller
{
    public function __construct(private readonly AvailabilityService $availability) {}

    #[StoreAvailabilitySwagger]
    public function store(StoreAvailabilityRequest $request): AvailabilityResource
    {
        return AvailabilityResource::make($this->availability->forDate($request->validated()['date']));
    }
}
