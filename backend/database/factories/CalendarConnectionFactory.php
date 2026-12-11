<?php

namespace Database\Factories;

use App\Models\CalendarConnection;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<CalendarConnection>
 */
class CalendarConnectionFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->company().' Demo',
            'provider' => 'fake',
            'timezone' => 'America/Los_Angeles',
        ];
    }
}
