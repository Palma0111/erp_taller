<?php

namespace Tests\Feature\Auth;

use App\Modules\Fuel\Models\FleetVehicle;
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
            'listar la flota' => ['GET', '/api/fleet/vehicles'],
            'buscar vehículo por placa' => ['GET', '/api/fleet/vehicles/search?plate=P123456'],
            'ver vehículo' => ['GET', '/api/fleet/vehicles/{vehicle}'],
            'editar datos propios del vehículo' => ['PATCH', '/api/fleet/vehicles/{vehicle}'],
            'taller del vehículo' => ['GET', '/api/fleet/vehicles/{vehicle}/workshop'],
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
        $vehicle = FleetVehicle::factory()->create();
        $order = WorkOrder::factory()->for($vehicle, 'vehicle')->create();
        $item = WorkOrderItem::factory()->for($order)->create();
        $vehicleBefore = $vehicle->fresh()->getAttributes();
        $orderBefore = $order->fresh()->getAttributes();
        $itemBefore = $item->fresh()->getAttributes();
        $uri = str_replace(
            ['{vehicle}', '{workOrder}', '{item}'],
            [(string) $vehicle->id, (string) $order->id, (string) $item->id],
            $uri,
        );

        $this->json($method, $uri, ['notes' => 'Cambio sin sesión', 'expected_km_per_gallon' => '1.00'])
            ->assertUnauthorized()
            ->assertExactJson([
                'error' => ['code' => 'UNAUTHENTICATED', 'message' => 'No autenticado.', 'details' => []],
            ]);

        $this->assertSame($vehicleBefore, $vehicle->fresh()->getAttributes());
        $this->assertDatabaseCount(WorkOrder::class, 1);
        $this->assertSame($orderBefore, $order->fresh()->getAttributes());
        $this->assertDatabaseCount(WorkOrderItem::class, 1);
        $this->assertSame($itemBefore, $item->fresh()->getAttributes());
    }
}
