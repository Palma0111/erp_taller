<?php

namespace Tests\Feature\Vehicles;

use App\Modules\Clients\Models\Client;
use App\Modules\Vehicles\Models\Vehicle;
use App\Modules\WorkOrders\Models\WorkOrder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class VehicleApiTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // Las rutas de negocio exigen sesión desde S2-T3.
        $this->actingAsUser();
    }

    private const VEHICLE_JSON_STRUCTURE = [
        'id', 'client_id', 'plate', 'brand', 'model', 'color', 'year', 'mileage', 'vin', 'created_at', 'updated_at',
    ];

    private const VALID_VIN = '1HGCM82633A004352';

    // --- GET /api/vehicles ------------------------------------------------

    public function test_index_returns_paginated_vehicles_ordered_by_plate(): void
    {
        Vehicle::factory()->create(['plate' => 'P300000']);
        Vehicle::factory()->create(['plate' => 'P100000']);
        Vehicle::factory()->create(['plate' => 'P200000']);

        $this->getJson('/api/vehicles')
            ->assertOk()
            ->assertJsonStructure([
                'data' => ['*' => self::VEHICLE_JSON_STRUCTURE],
                'links',
                'meta' => ['current_page', 'per_page', 'total'],
            ])
            ->assertJsonPath('meta.total', 3)
            ->assertJsonPath('data.*.plate', ['P100000', 'P200000', 'P300000']);
    }

    public function test_index_filters_by_client(): void
    {
        $client = Client::factory()->create();
        $own = Vehicle::factory()->count(2)->for($client)->create();
        Vehicle::factory()->create();

        $this->getJson("/api/vehicles?client_id={$client->id}")
            ->assertOk()
            ->assertJsonPath('meta.total', 2)
            ->assertJsonPath('data.*.id', $own->sortBy('plate')->pluck('id')->values()->all());
    }

    public function test_index_rejects_nonexistent_client_filter(): void
    {
        $this->assertValidationError($this->getJson('/api/vehicles?client_id=999999'), 'client_id');
    }

    // --- POST /api/vehicles -----------------------------------------------

    public function test_store_creates_vehicle_with_normalized_plate_and_vin(): void
    {
        $client = Client::factory()->create();

        $response = $this->postJson('/api/vehicles', $this->payload($client, [
            'plate' => ' p-123 456 ',
            'vin' => strtolower(self::VALID_VIN),
        ]))
            ->assertCreated()
            ->assertJsonStructure(['data' => [...self::VEHICLE_JSON_STRUCTURE, 'client' => ['id', 'name', 'phone']]])
            ->assertJsonPath('data.plate', 'P123456')
            ->assertJsonPath('data.vin', self::VALID_VIN)
            ->assertJsonPath('data.client.id', $client->id);

        $this->assertDatabaseHas('vehicles', [
            'id' => $response->json('data.id'),
            'plate' => 'P123456',
            'vin' => self::VALID_VIN,
        ]);
    }

    public function test_store_accepts_vehicle_without_vin(): void
    {
        $this->postJson('/api/vehicles', $this->payload(Client::factory()->create(), ['vin' => null]))
            ->assertCreated()
            ->assertJsonPath('data.vin', null);
    }

    public function test_store_rejects_duplicated_plate_even_with_different_format(): void
    {
        Vehicle::factory()->create(['plate' => 'P123456']);

        $this->postJson('/api/vehicles', $this->payload(Client::factory()->create(), ['plate' => 'p-123 456']))
            ->assertConflict()
            ->assertExactJson([
                'error' => [
                    'code' => 'VEHICLE_PLATE_TAKEN',
                    'message' => 'Ya existe un vehículo con la placa P123456.',
                    'details' => [],
                ],
            ]);

        $this->assertDatabaseCount('vehicles', 1);
    }

    public function test_store_rejects_duplicated_vin(): void
    {
        Vehicle::factory()->create(['vin' => self::VALID_VIN]);

        $this->postJson('/api/vehicles', $this->payload(Client::factory()->create(), [
            'vin' => strtolower(self::VALID_VIN),
        ]))
            ->assertConflict()
            ->assertJsonPath('error.code', 'VEHICLE_VIN_TAKEN');

        $this->assertDatabaseCount('vehicles', 1);
    }

    public function test_store_rejects_nonexistent_client(): void
    {
        $response = $this->postJson('/api/vehicles', [...$this->payload(Client::factory()->create()), 'client_id' => 999999]);

        $this->assertValidationError($response, 'client_id');
        $response->assertJsonFragment(['field' => 'client_id', 'message' => 'El cliente seleccionado no existe.']);
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    #[DataProvider('invalidVehiclePayloads')]
    public function test_store_rejects_invalid_data(array $overrides, string $field): void
    {
        $payload = $this->payload(Client::factory()->create(), $overrides);

        $this->assertValidationError($this->postJson('/api/vehicles', $payload), $field);
        $this->assertDatabaseCount('vehicles', 0);
    }

    /**
     * @return array<string, array{array<string, mixed>, string}>
     */
    public static function invalidVehiclePayloads(): array
    {
        $nextYear = (int) date('Y') + 1;

        return [
            'sin cliente' => [['client_id' => null], 'client_id'],
            'sin placa' => [['plate' => null], 'plate'],
            'placa solo con separadores' => [['plate' => ' - '], 'plate'],
            'placa con símbolos' => [['plate' => 'P.123/456'], 'plate'],
            'placa demasiado larga' => [['plate' => str_repeat('A', 16)], 'plate'],
            'sin marca' => [['brand' => null], 'brand'],
            'sin modelo' => [['model' => null], 'model'],
            'sin color' => [['color' => null], 'color'],
            'año anterior a 1950' => [['year' => 1949], 'year'],
            'año posterior al siguiente' => [['year' => $nextYear + 1], 'year'],
            'año no entero' => [['year' => 'dos mil'], 'year'],
            'kilometraje negativo' => [['mileage' => -1], 'mileage'],
            'kilometraje decimal' => [['mileage' => 10.5], 'mileage'],
            'VIN corto' => [['vin' => '1HGCM82633A00435'], 'vin'],
            'VIN largo' => [['vin' => '1HGCM82633A0043521'], 'vin'],
            'VIN con letra O' => [['vin' => '1HGCM82633A0O4352'], 'vin'],
        ];
    }

    public function test_store_accepts_year_limits(): void
    {
        $client = Client::factory()->create();

        // Sin VIN: cada vehículo necesita identificadores propios.
        $this->postJson('/api/vehicles', $this->payload($client, ['plate' => 'A1', 'vin' => null, 'year' => 1950]))->assertCreated();
        $this->postJson('/api/vehicles', $this->payload($client, ['plate' => 'A2', 'vin' => null, 'year' => (int) date('Y') + 1]))->assertCreated();
        $this->postJson('/api/vehicles', $this->payload($client, ['plate' => 'A3', 'vin' => null, 'mileage' => 0]))->assertCreated();
    }

    // --- GET /api/vehicles/{vehicle} --------------------------------------

    public function test_show_returns_vehicle_with_client(): void
    {
        $vehicle = Vehicle::factory()->create();

        $this->getJson("/api/vehicles/{$vehicle->id}")
            ->assertOk()
            ->assertJsonPath('data.id', $vehicle->id)
            ->assertJsonPath('data.plate', $vehicle->plate)
            ->assertJsonPath('data.client.name', $vehicle->client->name);
    }

    public function test_show_returns_404_for_missing_vehicle(): void
    {
        $this->assertVehicleNotFound($this->getJson('/api/vehicles/999999'));
    }

    // --- PUT /api/vehicles/{vehicle} --------------------------------------

    public function test_update_replaces_vehicle_data(): void
    {
        $vehicle = Vehicle::factory()->create(['vin' => self::VALID_VIN]);
        $newClient = Client::factory()->create();
        $payload = $this->payload($newClient, ['plate' => 'n-999 999', 'mileage' => 120000]);
        unset($payload['vin']);

        $this->putJson("/api/vehicles/{$vehicle->id}", $payload)
            ->assertOk()
            ->assertJsonPath('data.plate', 'N999999')
            ->assertJsonPath('data.client_id', $newClient->id)
            ->assertJsonPath('data.mileage', 120000)
            ->assertJsonPath('data.vin', null);
    }

    public function test_update_allows_keeping_its_own_plate_and_vin(): void
    {
        $vehicle = Vehicle::factory()->create(['plate' => 'P123456', 'vin' => self::VALID_VIN]);

        $this->putJson("/api/vehicles/{$vehicle->id}", $this->payload($vehicle->client, [
            'plate' => 'P-123456',
            'vin' => self::VALID_VIN,
            'color' => 'Rojo',
        ]))
            ->assertOk()
            ->assertJsonPath('data.color', 'Rojo');
    }

    public function test_update_rejects_plate_of_another_vehicle(): void
    {
        Vehicle::factory()->create(['plate' => 'P111111']);
        $vehicle = Vehicle::factory()->create(['plate' => 'P222222']);

        $this->putJson("/api/vehicles/{$vehicle->id}", $this->payload($vehicle->client, ['plate' => 'p 111 111']))
            ->assertConflict()
            ->assertJsonPath('error.code', 'VEHICLE_PLATE_TAKEN');

        $this->assertDatabaseHas('vehicles', ['id' => $vehicle->id, 'plate' => 'P222222']);
    }

    public function test_update_rejects_vin_of_another_vehicle(): void
    {
        Vehicle::factory()->create(['vin' => self::VALID_VIN]);
        $vehicle = Vehicle::factory()->create(['vin' => null]);

        $this->putJson("/api/vehicles/{$vehicle->id}", $this->payload($vehicle->client, ['vin' => self::VALID_VIN]))
            ->assertConflict()
            ->assertJsonPath('error.code', 'VEHICLE_VIN_TAKEN');
    }

    public function test_update_rejects_invalid_data(): void
    {
        $vehicle = Vehicle::factory()->create();

        $this->assertValidationError(
            $this->putJson("/api/vehicles/{$vehicle->id}", $this->payload($vehicle->client, ['year' => 1900])),
            'year',
        );
    }

    public function test_update_returns_404_for_missing_vehicle(): void
    {
        $this->assertVehicleNotFound(
            $this->putJson('/api/vehicles/999999', $this->payload(Client::factory()->create())),
        );
    }

    // --- DELETE /api/vehicles/{vehicle} -----------------------------------

    public function test_destroy_deletes_vehicle(): void
    {
        $vehicle = Vehicle::factory()->create();

        $this->deleteJson("/api/vehicles/{$vehicle->id}")->assertNoContent();

        $this->assertDatabaseMissing('vehicles', ['id' => $vehicle->id]);
        $this->assertDatabaseHas('clients', ['id' => $vehicle->client_id]);
    }

    public function test_destroy_rejects_vehicle_with_work_orders(): void
    {
        $order = WorkOrder::factory()->cancelled()->create();

        $this->deleteJson("/api/vehicles/{$order->vehicle_id}")
            ->assertConflict()
            ->assertExactJson([
                'error' => [
                    'code' => 'VEHICLE_HAS_WORK_ORDERS',
                    'message' => 'No se puede eliminar el vehículo porque tiene órdenes de trabajo.',
                    'details' => [],
                ],
            ]);

        $this->assertDatabaseHas('vehicles', ['id' => $order->vehicle_id]);
    }

    public function test_destroy_returns_404_for_missing_vehicle(): void
    {
        $this->assertVehicleNotFound($this->deleteJson('/api/vehicles/999999'));
    }

    // --- GET /api/vehicles/search -----------------------------------------

    #[DataProvider('plateSearchVariants')]
    public function test_search_ignores_case_spaces_and_hyphens(string $query): void
    {
        $vehicle = Vehicle::factory()->create(['plate' => 'P123456']);

        $this->getJson('/api/vehicles/search?plate='.urlencode($query))
            ->assertOk()
            ->assertJsonPath('data.id', $vehicle->id)
            ->assertJsonPath('data.client.id', $vehicle->client_id);
    }

    /**
     * @return array<string, array{string}>
     */
    public static function plateSearchVariants(): array
    {
        return [
            'exacta' => ['P123456'],
            'minúsculas' => ['p123456'],
            'con espacios' => ['P 123 456'],
            'con guiones' => ['P-123-456'],
            'mezcla' => [' p-123 456 '],
        ];
    }

    public function test_search_returns_404_when_plate_is_not_registered(): void
    {
        Vehicle::factory()->create(['plate' => 'P123456']);

        $this->assertVehicleNotFound($this->getJson('/api/vehicles/search?plate=P654321'));
    }

    public function test_search_requires_plate(): void
    {
        $this->assertValidationError($this->getJson('/api/vehicles/search'), 'plate');
    }

    // --- Ayudantes --------------------------------------------------------

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function payload(Client $client, array $overrides = []): array
    {
        return array_merge([
            'client_id' => $client->id,
            'plate' => 'P123456',
            'brand' => 'Toyota',
            'model' => 'Corolla',
            'color' => 'Blanco',
            'year' => 2020,
            'mileage' => 45000,
            'vin' => self::VALID_VIN,
        ], $overrides);
    }

    private function assertVehicleNotFound(TestResponse $response): void
    {
        $response->assertNotFound()->assertExactJson([
            'error' => [
                'code' => 'VEHICLE_NOT_FOUND',
                'message' => 'Vehículo no encontrado.',
                'details' => [],
            ],
        ]);
    }

    private function assertValidationError(TestResponse $response, string $field): void
    {
        $response->assertUnprocessable()
            ->assertJsonPath('error.code', 'VALIDATION_ERROR')
            ->assertJsonFragment(['field' => $field]);
    }
}
