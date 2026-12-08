<?php

namespace Tests\Feature\Auth;

use App\Modules\Clients\Models\Client;
use App\Modules\Vehicles\Models\Vehicle;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Sin sesión, toda ruta de negocio responde 401 en el formato de error común
 * y no toca los datos.
 */
class ProtectedRoutesTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @return array<string, array{string, string}>
     */
    public static function businessRoutes(): array
    {
        return [
            'listar clientes' => ['GET', '/api/clients'],
            'crear cliente' => ['POST', '/api/clients'],
            'ver cliente' => ['GET', '/api/clients/{client}'],
            'actualizar cliente' => ['PUT', '/api/clients/{client}'],
            'borrar cliente' => ['DELETE', '/api/clients/{client}'],
            'listar vehículos' => ['GET', '/api/vehicles'],
            'buscar vehículo por placa' => ['GET', '/api/vehicles/search?plate=P123456'],
            'crear vehículo' => ['POST', '/api/vehicles'],
            'ver vehículo' => ['GET', '/api/vehicles/{vehicle}'],
            'actualizar vehículo' => ['PUT', '/api/vehicles/{vehicle}'],
            'borrar vehículo' => ['DELETE', '/api/vehicles/{vehicle}'],
        ];
    }

    #[DataProvider('businessRoutes')]
    public function test_guest_receives_unauthenticated_error(string $method, string $uri): void
    {
        $vehicle = Vehicle::factory()->create();
        $uri = str_replace(
            ['{client}', '{vehicle}'],
            [(string) $vehicle->client_id, (string) $vehicle->id],
            $uri,
        );

        $this->json($method, $uri, ['name' => 'Cambio sin sesión'])
            ->assertUnauthorized()
            ->assertExactJson([
                'error' => ['code' => 'UNAUTHENTICATED', 'message' => 'No autenticado.', 'details' => []],
            ]);

        $this->assertDatabaseCount(Client::class, 1);
        $this->assertDatabaseCount(Vehicle::class, 1);
        $this->assertDatabaseMissing(Client::class, ['name' => 'Cambio sin sesión']);
    }
}
