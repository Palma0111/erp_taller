<?php

namespace Tests\Feature\Clients;

use App\Modules\Clients\Models\Client;
use App\Modules\Vehicles\Models\Vehicle;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ClientVehicleRelationshipTest extends TestCase
{
    use RefreshDatabase;

    public function test_client_has_many_vehicles(): void
    {
        $client = Client::factory()->create();
        $vehicles = Vehicle::factory()->count(2)->for($client)->create();
        Vehicle::factory()->create();

        $this->assertEqualsCanonicalizing(
            $vehicles->pluck('id')->all(),
            $client->vehicles->pluck('id')->all(),
        );
    }

    public function test_client_without_vehicles_returns_empty_collection(): void
    {
        $client = Client::factory()->create();

        $this->assertTrue($client->vehicles->isEmpty());
    }

    public function test_vehicle_belongs_to_client(): void
    {
        $client = Client::factory()->create();
        $vehicle = Vehicle::factory()->for($client)->create();

        $this->assertTrue($vehicle->client->is($client));
    }

    public function test_vehicle_factory_creates_its_own_client_when_none_is_given(): void
    {
        $vehicle = Vehicle::factory()->create();

        $this->assertInstanceOf(Client::class, $vehicle->client);
        $this->assertDatabaseHas('clients', ['id' => $vehicle->client_id]);
    }
}
