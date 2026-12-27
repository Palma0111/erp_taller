<?php

namespace Tests\Feature\Database;

use App\Modules\Fuel\Models\Driver;
use App\Modules\Fuel\Models\FleetSyncRun;
use App\Modules\Fuel\Models\FleetVehicle;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Fuel\UsesFleetMockFolder;
use Tests\TestCase;

/**
 * La flota no se captura: el seeder la trae con una sincronización del
 * proveedor simulado.
 */
class DatabaseSeederTest extends TestCase
{
    use RefreshDatabase;
    use UsesFleetMockFolder;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpFleetMockFolder();
    }

    protected function tearDown(): void
    {
        $this->tearDownFleetMockFolder();
        parent::tearDown();
    }

    public function test_seeder_syncs_the_fleet_from_the_provider(): void
    {
        $this->seed(DatabaseSeeder::class);

        $this->assertSame(15, FleetVehicle::query()->count());
        $this->assertSame(10, Driver::query()->count());
        $this->assertSame(1, FleetSyncRun::query()->count());
    }

    public function test_seeded_plates_are_normalized(): void
    {
        $this->seed(DatabaseSeeder::class);

        foreach (FleetVehicle::query()->pluck('plate') as $plate) {
            $this->assertMatchesRegularExpression('/^[A-Z0-9]+$/', $plate);
        }
    }
}
