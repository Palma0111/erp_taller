<?php

namespace Tests\Feature\Auth;

use App\Modules\Clients\Models\Client;
use App\Modules\Vehicles\Models\Vehicle;
use App\Modules\WorkOrders\Models\WorkOrder;
use App\Modules\WorkOrders\Models\WorkOrderItem;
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
            'listar órdenes' => ['GET', '/api/work-orders'],
            'abrir orden' => ['POST', '/api/work-orders'],
            'ver orden' => ['GET', '/api/work-orders/{workOrder}'],
            'actualizar orden' => ['PUT', '/api/work-orders/{workOrder}'],
            'cambiar estado de orden' => ['POST', '/api/work-orders/{workOrder}/status'],
            'agregar línea' => ['POST', '/api/work-orders/{workOrder}/items'],
            'actualizar línea' => ['PUT', '/api/work-orders/{workOrder}/items/{item}'],
            'quitar línea' => ['DELETE', '/api/work-orders/{workOrder}/items/{item}'],
        ];
    }

    #[DataProvider('businessRoutes')]
    public function test_guest_receives_unauthenticated_error(string $method, string $uri): void
    {
        $vehicle = Vehicle::factory()->create();
        $order = WorkOrder::factory()->for($vehicle)->create();
        $item = WorkOrderItem::factory()->for($order)->create();
        $orderBefore = $order->fresh()->getAttributes();
        $itemBefore = $item->fresh()->getAttributes();
        $uri = str_replace(
            ['{client}', '{vehicle}', '{workOrder}', '{item}'],
            [(string) $vehicle->client_id, (string) $vehicle->id, (string) $order->id, (string) $item->id],
            $uri,
        );

        $this->json($method, $uri, ['name' => 'Cambio sin sesión'])
            ->assertUnauthorized()
            ->assertExactJson([
                'error' => ['code' => 'UNAUTHENTICATED', 'message' => 'No autenticado.', 'details' => []],
            ]);

        $this->assertDatabaseCount(Client::class, 1);
        $this->assertDatabaseCount(Vehicle::class, 1);
        $this->assertDatabaseCount(WorkOrder::class, 1);
        $this->assertSame($orderBefore, $order->fresh()->getAttributes());
        $this->assertDatabaseCount(WorkOrderItem::class, 1);
        $this->assertSame($itemBefore, $item->fresh()->getAttributes());
        $this->assertDatabaseMissing(Client::class, ['name' => 'Cambio sin sesión']);
    }
}
