<?php

namespace Tests\Feature\Database;

use Illuminate\Database\QueryException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Verifica las restricciones definidas en las migraciones de clients y vehicles
 * directamente contra la base de datos, sin pasar por modelos ni validaciones.
 */
class ClientsVehiclesSchemaTest extends TestCase
{
    use RefreshDatabase;

    /** Código de MySQL/MariaDB: la fila hija apunta a un padre inexistente. */
    private const FK_PARENT_MISSING = 1452;

    /** Código de MySQL/MariaDB: el padre no se puede borrar porque tiene hijos. */
    private const FK_ROW_IS_REFERENCED = 1451;

    public function test_duplicate_plate_violates_unique_constraint(): void
    {
        $clientId = $this->insertClient();
        $this->insertVehicle($clientId, ['plate' => 'P123456']);

        $this->expectException(UniqueConstraintViolationException::class);

        $this->insertVehicle($clientId, ['plate' => 'P123456']);
    }

    public function test_duplicate_vin_violates_unique_constraint(): void
    {
        $clientId = $this->insertClient();
        $this->insertVehicle($clientId, ['plate' => 'P000001', 'vin' => '1HGCM82633A004352']);

        $this->expectException(UniqueConstraintViolationException::class);

        $this->insertVehicle($clientId, ['plate' => 'P000002', 'vin' => '1HGCM82633A004352']);
    }

    public function test_several_vehicles_without_vin_are_allowed(): void
    {
        $clientId = $this->insertClient();
        $this->insertVehicle($clientId, ['plate' => 'P000001', 'vin' => null]);
        $this->insertVehicle($clientId, ['plate' => 'P000002', 'vin' => null]);

        $this->assertDatabaseCount('vehicles', 2);
    }

    public function test_vehicle_with_nonexistent_client_violates_foreign_key(): void
    {
        $exception = $this->catchQueryException(
            fn () => $this->insertVehicle(999_999),
        );

        $this->assertSame(self::FK_PARENT_MISSING, $exception->errorInfo[1]);
    }

    public function test_client_with_vehicles_cannot_be_deleted(): void
    {
        $clientId = $this->insertClient();
        $this->insertVehicle($clientId);

        $exception = $this->catchQueryException(
            fn () => DB::table('clients')->where('id', $clientId)->delete(),
        );

        $this->assertSame(self::FK_ROW_IS_REFERENCED, $exception->errorInfo[1]);
        $this->assertDatabaseHas('clients', ['id' => $clientId]);
    }

    public function test_client_without_vehicles_can_be_deleted(): void
    {
        $clientId = $this->insertClient();

        DB::table('clients')->where('id', $clientId)->delete();

        $this->assertDatabaseMissing('clients', ['id' => $clientId]);
    }

    private function insertClient(): int
    {
        return DB::table('clients')->insertGetId([
            'name' => 'Cliente de prueba',
            'phone' => '+50370000000',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function insertVehicle(int $clientId, array $overrides = []): void
    {
        DB::table('vehicles')->insert(array_merge([
            'client_id' => $clientId,
            'plate' => 'P123456',
            'brand' => 'Toyota',
            'model' => 'Corolla',
            'color' => 'Blanco',
            'year' => 2020,
            'mileage' => 45000,
            'vin' => null,
            'created_at' => now(),
            'updated_at' => now(),
        ], $overrides));
    }

    private function catchQueryException(callable $callback): QueryException
    {
        try {
            $callback();
        } catch (QueryException $exception) {
            return $exception;
        }

        $this->fail('Se esperaba una QueryException y no se lanzó ninguna.');
    }
}
