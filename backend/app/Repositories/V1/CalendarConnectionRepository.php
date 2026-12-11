<?php

namespace App\Repositories\V1;

use App\Models\CalendarConnection;
use Closure;

class CalendarConnectionRepository
{
    public function __construct(private readonly CalendarConnection $calendarConnection) {}

    public function findByName(string $name): CalendarConnection
    {
        return $this->calendarConnection->newQuery()->where('name', $name)->orderBy('id')->firstOrFail();
    }

    /**
     * @template T
     *
     * @param  Closure(CalendarConnection): T  $callback
     * @return T
     */
    public function withLock(string $name, Closure $callback): mixed
    {
        return $this->calendarConnection->getConnection()->transaction(function () use ($name, $callback) {
            $calendar = $this->calendarConnection->newQuery()->where('name', $name)->orderBy('id')->lockForUpdate()->firstOrFail();

            return $callback($calendar);
        });
    }
}
