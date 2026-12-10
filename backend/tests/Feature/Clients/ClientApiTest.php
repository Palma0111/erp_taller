<?php

namespace Tests\Feature\Clients;

use App\Modules\Clients\Models\Client;
use App\Modules\Vehicles\Models\Vehicle;
use App\Modules\WorkOrders\Models\WorkOrder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class ClientApiTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // Las rutas de negocio exigen sesión desde S2-T3.
        $this->actingAsUser();
    }

    private const CLIENT_JSON_STRUCTURE = [
        'id', 'name', 'phone', 'email', 'address', 'notes', 'created_at', 'updated_at',
    ];

    // --- GET /api/clients -------------------------------------------------

    public function test_index_returns_paginated_clients_ordered_by_name(): void
    {
        Client::factory()->create(['name' => 'Carlos']);
        Client::factory()->create(['name' => 'Ana']);
        Client::factory()->create(['name' => 'Beatriz']);

        $this->getJson('/api/clients')
            ->assertOk()
            ->assertJsonStructure([
                'data' => ['*' => self::CLIENT_JSON_STRUCTURE],
                'links',
                'meta' => ['current_page', 'per_page', 'total', 'last_page'],
            ])
            ->assertJsonPath('meta.per_page', 15)
            ->assertJsonPath('meta.total', 3)
            ->assertJsonPath('data.*.name', ['Ana', 'Beatriz', 'Carlos']);
    }

    public function test_index_respects_per_page(): void
    {
        Client::factory()->count(5)->create();

        $this->getJson('/api/clients?per_page=2&page=3')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('meta.per_page', 2)
            ->assertJsonPath('meta.current_page', 3);
    }

    public function test_index_rejects_per_page_above_limit(): void
    {
        $this->assertValidationError($this->getJson('/api/clients?per_page=101'), 'per_page');
    }

    // --- POST /api/clients ------------------------------------------------

    public function test_store_creates_client(): void
    {
        $payload = [
            'name' => 'María López',
            'phone' => '+50371234567',
            'email' => 'maria@example.com',
            'address' => 'Colonia Escalón, San Salvador',
            'notes' => 'Prefiere contacto por WhatsApp.',
        ];

        $response = $this->postJson('/api/clients', $payload)
            ->assertCreated()
            ->assertJsonStructure(['data' => self::CLIENT_JSON_STRUCTURE])
            ->assertJson(['data' => $payload]);

        $this->assertDatabaseHas('clients', ['id' => $response->json('data.id'), ...$payload]);
    }

    public function test_store_accepts_only_required_fields(): void
    {
        $this->postJson('/api/clients', ['name' => 'Juan Pérez', 'phone' => '22223333'])
            ->assertCreated()
            ->assertJsonPath('data.email', null)
            ->assertJsonPath('data.address', null)
            ->assertJsonPath('data.notes', null);
    }

    public function test_store_converts_empty_optional_strings_to_null(): void
    {
        $this->postJson('/api/clients', [
            'name' => 'Juan Pérez',
            'phone' => '22223333',
            'email' => '',
            'address' => '',
        ])
            ->assertCreated()
            ->assertJsonPath('data.email', null)
            ->assertJsonPath('data.address', null);
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    #[DataProvider('invalidClientPayloads')]
    public function test_store_rejects_invalid_data(array $overrides, string $field): void
    {
        $payload = array_merge(['name' => 'Juan Pérez', 'phone' => '+50370000000'], $overrides);

        $this->assertValidationError($this->postJson('/api/clients', $payload), $field);
        $this->assertDatabaseCount('clients', 0);
    }

    /**
     * @return array<string, array{array<string, mixed>, string}>
     */
    public static function invalidClientPayloads(): array
    {
        return [
            'sin nombre' => [['name' => null], 'name'],
            'nombre demasiado largo' => [['name' => str_repeat('a', 151)], 'name'],
            'sin teléfono' => [['phone' => null], 'phone'],
            'teléfono con letras' => [['phone' => '7000-ABCD'], 'phone'],
            'teléfono con guiones' => [['phone' => '7000-0000'], 'phone'],
            'teléfono con espacios' => [['phone' => '7000 0000'], 'phone'],
            'teléfono con + en medio' => [['phone' => '503+70000000'], 'phone'],
            'teléfono demasiado largo' => [['phone' => str_repeat('1', 21)], 'phone'],
            'email inválido' => [['email' => 'no-es-un-correo'], 'email'],
            'dirección demasiado larga' => [['address' => str_repeat('a', 256)], 'address'],
        ];
    }

    public function test_validation_messages_are_in_spanish(): void
    {
        $this->postJson('/api/clients', ['phone' => '70-00'])
            ->assertUnprocessable()
            ->assertJsonPath('error.details', [
                ['field' => 'name', 'message' => 'El campo nombre es obligatorio.'],
                ['field' => 'phone', 'message' => 'El teléfono solo puede contener dígitos y un signo + al inicio.'],
            ]);
    }

    // --- GET /api/clients/{client} ----------------------------------------

    public function test_show_returns_client(): void
    {
        $client = Client::factory()->create();

        $this->getJson("/api/clients/{$client->id}")
            ->assertOk()
            ->assertJsonPath('data.id', $client->id)
            ->assertJsonPath('data.name', $client->name)
            ->assertJsonPath('data.phone', $client->phone);
    }

    public function test_show_returns_404_for_missing_client(): void
    {
        $this->assertClientNotFound($this->getJson('/api/clients/999999'));
    }

    // --- PUT /api/clients/{client} ----------------------------------------

    public function test_update_replaces_client_data(): void
    {
        $client = Client::factory()->create(['email' => 'antes@example.com']);
        $payload = ['name' => 'Nombre nuevo', 'phone' => '+50379999999'];

        $this->putJson("/api/clients/{$client->id}", $payload)
            ->assertOk()
            ->assertJsonPath('data.name', 'Nombre nuevo')
            ->assertJsonPath('data.phone', '+50379999999')
            ->assertJsonPath('data.email', null);

        $this->assertDatabaseHas('clients', ['id' => $client->id, 'name' => 'Nombre nuevo', 'email' => null]);
    }

    public function test_update_rejects_invalid_data(): void
    {
        $client = Client::factory()->create();

        $this->assertValidationError(
            $this->putJson("/api/clients/{$client->id}", ['name' => 'Nombre', 'phone' => 'abc']),
            'phone',
        );
        $this->assertDatabaseHas('clients', ['id' => $client->id, 'phone' => $client->phone]);
    }

    public function test_update_returns_404_for_missing_client(): void
    {
        $this->assertClientNotFound(
            $this->putJson('/api/clients/999999', ['name' => 'Nombre', 'phone' => '70000000']),
        );
    }

    // --- DELETE /api/clients/{client} -------------------------------------

    public function test_destroy_deletes_client_without_vehicles(): void
    {
        $client = Client::factory()->create();

        $this->deleteJson("/api/clients/{$client->id}")->assertNoContent();

        $this->assertDatabaseMissing('clients', ['id' => $client->id]);
    }

    public function test_destroy_rejects_client_with_vehicles(): void
    {
        $client = Client::factory()->create();
        Vehicle::factory()->for($client)->create();

        $this->deleteJson("/api/clients/{$client->id}")
            ->assertConflict()
            ->assertExactJson([
                'error' => [
                    'code' => 'CLIENT_HAS_VEHICLES',
                    'message' => 'No se puede eliminar el cliente porque tiene vehículos registrados.',
                    'details' => [],
                ],
            ]);

        $this->assertDatabaseHas('clients', ['id' => $client->id]);
    }

    public function test_destroy_rejects_client_with_work_orders_but_no_vehicles(): void
    {
        // La OT guarda al cliente del momento; después el vehículo cambió de dueño.
        $order = WorkOrder::factory()->delivered()->create();
        $order->vehicle->update(['client_id' => Client::factory()->create()->id]);

        $this->deleteJson("/api/clients/{$order->client_id}")
            ->assertConflict()
            ->assertExactJson([
                'error' => [
                    'code' => 'CLIENT_HAS_WORK_ORDERS',
                    'message' => 'No se puede eliminar el cliente porque tiene órdenes de trabajo.',
                    'details' => [],
                ],
            ]);

        $this->assertDatabaseHas('clients', ['id' => $order->client_id]);
    }

    public function test_destroy_returns_404_for_missing_client(): void
    {
        $this->assertClientNotFound($this->deleteJson('/api/clients/999999'));
    }

    // --- Ayudantes --------------------------------------------------------

    private function assertClientNotFound(TestResponse $response): void
    {
        $response->assertNotFound()->assertExactJson([
            'error' => [
                'code' => 'CLIENT_NOT_FOUND',
                'message' => 'Cliente no encontrado.',
                'details' => [],
            ],
        ]);
    }

    private function assertValidationError(TestResponse $response, string $field): void
    {
        $response->assertUnprocessable()
            ->assertJsonPath('error.code', 'VALIDATION_ERROR')
            ->assertJsonPath('error.message', 'Los datos enviados no son válidos.')
            ->assertJsonFragment(['field' => $field]);
    }
}
