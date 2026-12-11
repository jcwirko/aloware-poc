<?php

namespace Database\Seeders;

use App\Models\CalendarConnection;
use Illuminate\Database\Seeder;

class CalendarConnectionSeeder extends Seeder
{
    public function run(): void
    {
        CalendarConnection::query()->firstOrCreate(
            ['name' => config('booking.calendar_name')],
            [
                'provider' => 'fake',
                'timezone' => config('booking.timezone'),
            ],
        );
    }
}
