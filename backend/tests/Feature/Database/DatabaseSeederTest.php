<?php

namespace Tests\Feature\Database;

use App\Modules\Clients\Models\Client;
use App\Modules\Vehicles\Models\Vehicle;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DatabaseSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_seeder_creates_ten_clients_and_fifteen_vehicles(): void
    {
        $this->seed(DatabaseSeeder::class);

        $this->assertDatabaseCount('clients', 10);
        $this->assertDatabaseCount('vehicles', 15);
    }

    public function test_seeder_leaves_clients_without_vehicles(): void
    {
        $this->seed(DatabaseSeeder::class);

        $this->assertSame(2, Client::query()->doesntHave('vehicles')->count());
    }

    public function test_seeded_plates_are_normalized(): void
    {
        $this->seed(DatabaseSeeder::class);

        foreach (Vehicle::query()->pluck('plate') as $plate) {
            $this->assertMatchesRegularExpression('/^[A-Z0-9]+$/', $plate);
        }
    }
}
