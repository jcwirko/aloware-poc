<?php

use Database\Seeders\DatabaseSeeder;

test('seeds the Aloware demo calendar with Pacific time', function () {
    $this->seed(DatabaseSeeder::class);

    $this->assertDatabaseHas('calendar_connections', [
        'name' => 'Aloware Demo',
        'provider' => 'fake',
        'timezone' => 'America/Los_Angeles',
    ]);
});

test('can seed repeatedly without duplicating the calendar or creating bookings', function () {
    $this->seed(DatabaseSeeder::class);

    $this->seed(DatabaseSeeder::class);

    $this->assertDatabaseCount('calendar_connections', 1);
    $this->assertDatabaseCount('bookings', 0);
});
