<?php

namespace Database\Seeders;

use App\Models\CalendarConnection;
use Illuminate\Database\Seeder;

class CalendarConnectionSeeder extends Seeder
{
    public function run(): void
    {
        CalendarConnection::query()->firstOrCreate(
            ['name' => 'Aloware Demo'],
            [
                'provider' => 'fake',
                'timezone' => 'America/Los_Angeles',
            ],
        );
    }
}
