<?php

namespace Tests\Feature\Database;

use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * Verifica las restricciones de work_orders y work_order_items directamente
 * contra la base de datos, sin pasar por modelos ni validaciones.
 */
class WorkOrdersSchemaTest extends TestCase
{
    use RefreshDatabase;

    /** Código de MySQL/MariaDB: la fila hija apunta a un padre inexistente. */
    private const FK_PARENT_MISSING = 1452;

    /** Código de MySQL/MariaDB: el padre no se puede borrar porque tiene hijos. */
    private const FK_ROW_IS_REFERENCED = 1451;

    public function test_vehicle_with_work_orders_cannot_be_deleted(): void
    {
        $order = $this->insertWorkOrder();

        $this->assertParentIsProtected('vehicles', $order['vehicle_id']);
    }

    public function test_client_with_work_orders_cannot_be_deleted_even_without_vehicles(): void
    {
        // La OT guarda al cliente de ese momento; después el vehículo cambió de dueño.
        $order = $this->insertWorkOrder();
        DB::table('vehicles')->where('id', $order['vehicle_id'])->update([
            'client_id' => $this->insertClient('Nuevo dueño'),
        ]);

        $this->assertParentIsProtected('clients', $order['client_id']);
    }

    public function test_user_with_work_orders_cannot_be_deleted(): void
    {
        $order = $this->insertWorkOrder();

        $this->assertParentIsProtected('users', $order['created_by']);
    }

    public function test_work_order_with_nonexistent_vehicle_violates_foreign_key(): void
    {
        $exception = $this->catchQueryException(
            fn () => $this->insertWorkOrder(['vehicle_id' => 999_999]),
        );

        $this->assertSame(self::FK_PARENT_MISSING, $exception->errorInfo[1]);
    }

    public function test_item_with_nonexistent_work_order_violates_foreign_key(): void
    {
        $exception = $this->catchQueryException(fn () => $this->insertItem(999_999));

        $this->assertSame(self::FK_PARENT_MISSING, $exception->errorInfo[1]);
    }

    public function test_deleting_a_work_order_deletes_its_items(): void
    {
        $order = $this->insertWorkOrder();
        $this->insertItem($order['id']);
        $this->insertItem($order['id']);

        DB::table('work_orders')->where('id', $order['id'])->delete();

        $this->assertDatabaseMissing('work_order_items', ['work_order_id' => $order['id']]);
    }

    public function test_quantities_and_prices_keep_two_decimals(): void
    {
        $order = $this->insertWorkOrder();
        $itemId = $this->insertItem($order['id'], quantity: '1.25', unitPrice: '9999999999.99');

        $item = DB::table('work_order_items')->find($itemId);

        $this->assertSame('1.25', (string) $item->quantity);
        $this->assertSame('9999999999.99', (string) $item->unit_price);
    }

    public function test_optional_columns_accept_null(): void
    {
        $order = $this->insertWorkOrder();

        $this->assertDatabaseHas('work_orders', [
            'id' => $order['id'],
            'diagnosis' => null,
            'notes' => null,
            'promised_at' => null,
            'started_at' => null,
            'completed_at' => null,
            'delivered_at' => null,
            'cancelled_at' => null,
        ]);
    }

    public function test_work_orders_have_the_indexes_the_queries_need(): void
    {
        $indexes = collect(Schema::getIndexes('work_orders'))->pluck('columns');

        $this->assertContains(['vehicle_id', 'status'], $indexes);
        $this->assertContains(['client_id'], $indexes);
        $this->assertContains(['created_by'], $indexes);
        $this->assertContains(['status'], $indexes);
    }

    private function assertParentIsProtected(string $table, int $id): void
    {
        $exception = $this->catchQueryException(
            fn () => DB::table($table)->where('id', $id)->delete(),
        );

        $this->assertSame(self::FK_ROW_IS_REFERENCED, $exception->errorInfo[1]);
        $this->assertDatabaseHas($table, ['id' => $id]);
    }

    private function insertClient(string $name = 'Cliente de prueba'): int
    {
        return DB::table('clients')->insertGetId([
            'name' => $name,
            'phone' => '+50370000000',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array{id: int, vehicle_id: int, client_id: int, created_by: int}
     */
    private function insertWorkOrder(array $overrides = []): array
    {
        $clientId = $this->insertClient();
        $values = [
            'vehicle_id' => DB::table('vehicles')->insertGetId([
                'client_id' => $clientId,
                'plate' => 'P'.fake()->unique()->numerify('######'),
                'brand' => 'Toyota',
                'model' => 'Corolla',
                'color' => 'Gris',
                'year' => 2020,
                'mileage' => 50_000,
                'created_at' => now(),
                'updated_at' => now(),
            ]),
            'client_id' => $clientId,
            'created_by' => DB::table('users')->insertGetId([
                'name' => 'Recepción',
                'email' => fake()->unique()->safeEmail(),
                'password' => 'sin-uso',
                'role' => 'reception',
                'created_at' => now(),
                'updated_at' => now(),
            ]),
            'status' => 'received',
            'mileage_in' => 50_100,
            'reported_issue' => 'Ruido al frenar.',
            'created_at' => now(),
            'updated_at' => now(),
            ...$overrides,
        ];

        $id = DB::table('work_orders')->insertGetId($values);

        return [
            'id' => $id,
            'vehicle_id' => $values['vehicle_id'],
            'client_id' => $values['client_id'],
            'created_by' => $values['created_by'],
        ];
    }

    private function insertItem(int $workOrderId, string $quantity = '1.00', string $unitPrice = '25.00'): int
    {
        return DB::table('work_order_items')->insertGetId([
            'work_order_id' => $workOrderId,
            'type' => 'labor',
            'description' => 'Cambio de pastillas de freno',
            'quantity' => $quantity,
            'unit_price' => $unitPrice,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function catchQueryException(callable $callback): QueryException
    {
        try {
            $callback();
        } catch (QueryException $exception) {
            return $exception;
        }

        $this->fail('Se esperaba que la base de datos rechazara la operación.');
    }
}
