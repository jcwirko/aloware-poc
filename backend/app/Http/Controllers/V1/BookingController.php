<?php

namespace App\Http\Controllers\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\V1\ShowBookingRequest;
use App\Http\Requests\V1\StoreBookingRequest;
use App\Http\Resources\V1\BookingResource;
use App\Repositories\V1\BookingRepository;
use App\Repositories\V1\CalendarConnectionRepository;
use App\Services\V1\BookingService;
use App\Swagger\V1\Booking\ShowBookingSwagger;
use App\Swagger\V1\Booking\StoreBookingSwagger;

class BookingController extends Controller
{
    public function __construct(private readonly BookingService $bookings) {}

    #[ShowBookingSwagger]
    public function show(ShowBookingRequest $request, CalendarConnectionRepository $calendars, BookingRepository $bookings): BookingResource
    {
        $calendar = $calendars->findByName(config('booking.calendar_name'));

        return BookingResource::make($bookings->findById($calendar, $request->validated()['booking']));
    }

    #[StoreBookingSwagger]
    public function store(StoreBookingRequest $request): BookingResource
    {
        return BookingResource::make($this->bookings->create($request->validated()));
    }
}
