<?php

namespace Tests\Feature\Fuel;

use App\Modules\Fuel\Enums\FleetSyncTrigger;
use App\Modules\Fuel\Models\FleetSyncRun;
use App\Modules\Fuel\Services\FleetSyncService;
use App\Modules\Fuel\Support\FleetMockStore;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

/**
 * Comando fleet:sync y su tarea programada (Issue #69).
 */
class FleetSyncCommandTest extends TestCase
{
    use RefreshDatabase;
    use UsesFleetMockFolder;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpFleetMockFolder();
        FleetMockStore::fromConfig()->reset();
    }

    protected function tearDown(): void
    {
        $this->tearDownFleetMockFolder();
        parent::tearDown();
    }

    public function test_syncs_and_prints_what_changed(): void
    {
        $this->artisan('fleet:mock', ['accion' => 'invalido'])->assertSuccessful();

        $this->artisan('fleet:sync')
            ->expectsOutput('Vehículos: 15 creados, 0 actualizados, 0 reactivados, 0 desactivados, 2 omitidos.')
            ->expectsOutput('Conductores: 10 creados, 0 actualizados, 0 reactivados, 0 desactivados, 0 omitidos.')
            ->expectsOutput('Omitido el vehículo FL-0016: No trae placa.')
            ->expectsOutputToContain('correcta.')
            ->assertSuccessful();

        $this->assertSame(FleetSyncTrigger::Command, FleetSyncRun::query()->sole()->trigger);
        $this->assertNull(FleetSyncRun::query()->sole()->triggered_by);
    }

    public function test_fails_when_the_provider_is_down(): void
    {
        $this->artisan('fleet:mock', ['accion' => 'caida'])->assertSuccessful();

        $this->artisan('fleet:sync')
            ->expectsOutputToContain('fallida: El proveedor de la flota no está disponible')
            ->assertFailed();
    }

    public function test_fails_without_syncing_while_another_runs(): void
    {
        $lock = Cache::lock(FleetSyncService::LOCK_NAME, 60);
        $lock->get();

        $this->artisan('fleet:sync')
            ->expectsOutput('Ya hay una sincronización de la flota en curso. Espera a que termine.')
            ->assertFailed();

        $lock->release();
        $this->assertDatabaseCount('fleet_sync_runs', 0);
    }

    public function test_is_scheduled_every_hour_without_overlapping(): void
    {
        $events = collect($this->app->make(Schedule::class)->events())
            ->filter(fn ($event): bool => str_contains((string) $event->command, 'fleet:sync'));

        $this->assertCount(1, $events);
        $this->assertSame('0 * * * *', $events->first()->expression);
        $this->assertTrue($events->first()->withoutOverlapping);
    }
}
