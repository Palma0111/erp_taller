<?php

namespace Tests\Feature\Fuel;

use App\Models\User;
use App\Modules\Auth\Enums\Role;
use App\Modules\Fuel\Enums\FuelType;
use App\Modules\Fuel\Models\FuelTank;
use App\Modules\Fuel\Services\FuelStockService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Rutas de los tanques, sus entradas, ajustes e historial (Issue #70).
 */
class FuelTankApiTest extends TestCase
{
    use RefreshDatabase;

    private const TANK_JSON_STRUCTURE = [
        'id', 'name', 'fuel_type', 'fuel_type_label', 'capacity', 'min_stock', 'stock', 'free_capacity',
        'low_stock', 'average_cost', 'stock_value', 'fuel_type_locked', 'is_active', 'created_at', 'updated_at',
    ];

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = $this->actingAsRole(Role::Admin);
    }

    private function actingAsRole(Role $role): User
    {
        $user = User::factory()->role($role)->create();
        Sanctum::actingAs($user);

        return $user;
    }

    private function fill(FuelTank $tank, string $gallons, string $cost): void
    {
        $this->app->make(FuelStockService::class)->registerEntry($tank->id, $gallons, $cost, null, null, $this->admin->id);
    }

    /**
     * @return array<string, mixed>
     */
    private function tankBody(array $overrides = []): array
    {
        return [
            'name' => 'Tanque principal',
            'fuel_type' => 'diesel',
            'capacity' => '2500',
            'min_stock' => '300.5',
            'is_active' => true,
            ...$overrides,
        ];
    }

    // --- GET /api/fuel/tanks ------------------------------------------------

    public function test_index_lists_active_tanks_by_name(): void
    {
        FuelTank::factory()->create(['name' => 'Tanque regular']);
        FuelTank::factory()->create(['name' => 'Tanque diésel']);
        FuelTank::factory()->inactive()->create(['name' => 'Tanque viejo']);

        $this->getJson('/api/fuel/tanks')
            ->assertOk()
            ->assertJsonStructure(['data' => ['*' => self::TANK_JSON_STRUCTURE], 'meta', 'links'])
            ->assertJsonPath('meta.total', 2)
            ->assertJsonPath('data.0.name', 'Tanque diésel')
            ->assertJsonPath('data.1.name', 'Tanque regular');

        $this->getJson('/api/fuel/tanks?include_inactive=1')->assertJsonPath('meta.total', 3);
    }

    public function test_index_searches_by_name_and_filters_by_fuel(): void
    {
        FuelTank::factory()->create(['name' => 'Planta norte']);
        FuelTank::factory()->fuel(FuelType::Regular)->create(['name' => 'Planta sur']);

        $this->getJson('/api/fuel/tanks?search=NORTE')
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.name', 'Planta norte');

        $this->getJson('/api/fuel/tanks?fuel_type=regular')
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.name', 'Planta sur')
            ->assertJsonPath('data.0.fuel_type_label', 'Regular');

        $this->getJson('/api/fuel/tanks?fuel_type=glp')
            ->assertUnprocessable()
            ->assertJsonPath('error.details.0.field', 'fuel_type');
    }

    // --- GET /api/fuel/tanks/{id} -------------------------------------------

    public function test_show_returns_the_stock_figures_as_text(): void
    {
        $tank = FuelTank::factory()->create(['capacity' => '2000', 'min_stock' => '200']);
        $this->fill($tank, '1000', '3.8');
        $this->fill($tank, '500', '4.1');

        $this->getJson("/api/fuel/tanks/{$tank->id}")
            ->assertOk()
            ->assertJsonPath('data.capacity', '2000.000')
            ->assertJsonPath('data.min_stock', '200.000')
            ->assertJsonPath('data.stock', '1500.000')
            ->assertJsonPath('data.free_capacity', '500.000')
            ->assertJsonPath('data.low_stock', false)
            ->assertJsonPath('data.average_cost', '3.9000')
            ->assertJsonPath('data.stock_value', '5850.0000')
            ->assertJsonPath('data.fuel_type', 'diesel')
            ->assertJsonPath('data.fuel_type_label', 'Diésel')
            ->assertJsonPath('data.fuel_type_locked', true);
    }

    public function test_a_tank_at_its_minimum_is_low(): void
    {
        $tank = FuelTank::factory()->create(['min_stock' => '200']);
        $this->fill($tank, '200', '4');

        $this->getJson("/api/fuel/tanks/{$tank->id}")->assertJsonPath('data.low_stock', true);
    }

    public function test_a_tank_without_a_minimum_is_never_low(): void
    {
        $tank = FuelTank::factory()->create(['min_stock' => '0']);

        $this->getJson("/api/fuel/tanks/{$tank->id}")->assertJsonPath('data.low_stock', false);
    }

    public function test_index_filters_the_tanks_at_or_below_their_minimum(): void
    {
        $atMinimum = FuelTank::factory()->create(['name' => 'A', 'min_stock' => '200']);
        $this->fill($atMinimum, '200', '4');
        FuelTank::factory()->create(['name' => 'B', 'min_stock' => '200']);
        $above = FuelTank::factory()->create(['min_stock' => '200']);
        $this->fill($above, '200.001', '4');
        FuelTank::factory()->create(['min_stock' => '0']);
        FuelTank::factory()->inactive()->create(['min_stock' => '200']);

        $response = $this->getJson('/api/fuel/tanks?low_stock=1')->assertOk();

        $this->assertSame(['A', 'B'], $response->json('data.*.name'));
        $this->assertSame([true, true], $response->json('data.*.low_stock'));
        $this->getJson('/api/fuel/tanks?low_stock=quizas')->assertUnprocessable()->assertJsonPath('error.details.0.field', 'low_stock');
    }

    public function test_show_responds_404_for_an_unknown_tank(): void
    {
        $this->getJson('/api/fuel/tanks/999999')
            ->assertNotFound()
            ->assertJsonPath('error.code', 'FUEL_TANK_NOT_FOUND');
    }

    // --- POST /api/fuel/tanks -----------------------------------------------

    public function test_store_creates_an_empty_tank_and_ignores_stock_and_cost(): void
    {
        $this->postJson('/api/fuel/tanks', $this->tankBody(['name' => '  Tanque principal  ', 'stock' => 999, 'average_cost' => 5]))
            ->assertCreated()
            ->assertJsonStructure(['data' => self::TANK_JSON_STRUCTURE])
            ->assertJsonPath('data.name', 'Tanque principal')
            ->assertJsonPath('data.capacity', '2500.000')
            ->assertJsonPath('data.min_stock', '300.500')
            ->assertJsonPath('data.stock', '0.000')
            ->assertJsonPath('data.average_cost', '0.0000')
            ->assertJsonPath('data.stock_value', '0.0000')
            ->assertJsonPath('data.fuel_type_locked', false)
            ->assertJsonPath('data.is_active', true);
    }

    public function test_store_defaults_the_minimum_to_zero(): void
    {
        $body = $this->tankBody();
        unset($body['min_stock'], $body['is_active']);

        $this->postJson('/api/fuel/tanks', $body)
            ->assertCreated()
            ->assertJsonPath('data.min_stock', '0.000')
            ->assertJsonPath('data.is_active', true);
    }

    public function test_store_rejects_a_repeated_name_ignoring_case_and_accents(): void
    {
        FuelTank::factory()->create(['name' => 'Tanque Diésel']);

        $this->postJson('/api/fuel/tanks', $this->tankBody(['name' => 'TANQUE DIESEL']))
            ->assertConflict()
            ->assertJsonPath('error.code', 'FUEL_TANK_NAME_TAKEN')
            ->assertJsonPath('error.details.0.field', 'name');
    }

    /**
     * @return array<string, array{array<string, mixed>, string, string}>
     */
    public static function invalidTanks(): array
    {
        return [
            'sin nombre' => [['name' => '   '], 'name', 'El campo nombre es obligatorio.'],
            'combustible desconocido' => [['fuel_type' => 'glp'], 'fuel_type', 'El valor del campo combustible no es válido.'],
            'capacidad en cero' => [['capacity' => 0], 'capacity', 'La capacidad debe ser mayor que 0.'],
            'capacidad con 4 decimales' => [['capacity' => '100.0001'], 'capacity', 'La capacidad puede tener como máximo 3 decimales.'],
            'capacidad sobre el tope' => [['capacity' => '1000000'], 'capacity', 'El campo capacidad no puede ser mayor que 999999.999.'],
            'mínimo sobre la capacidad' => [['min_stock' => '2500.001'], 'min_stock', 'La existencia mínima no puede pasar la capacidad.'],
            'mínimo negativo' => [['min_stock' => -1], 'min_stock', 'El campo existencia mínima no puede ser menor que 0.'],
        ];
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    #[DataProvider('invalidTanks')]
    public function test_store_validates_the_tank(array $overrides, string $field, string $message): void
    {
        $this->postJson('/api/fuel/tanks', $this->tankBody($overrides))
            ->assertUnprocessable()
            ->assertJsonPath('error.code', 'VALIDATION_ERROR')
            ->assertJsonPath('error.details.0.field', $field)
            ->assertJsonPath('error.details.0.message', $message);
    }

    // --- PUT /api/fuel/tanks/{id} -------------------------------------------

    public function test_update_replaces_the_tank(): void
    {
        $tank = FuelTank::factory()->create(['min_stock' => '200']);
        $body = $this->tankBody(['name' => 'Tanque gasolina', 'fuel_type' => 'regular', 'capacity' => '1000', 'is_active' => false]);
        unset($body['min_stock']);

        $this->putJson("/api/fuel/tanks/{$tank->id}", $body)
            ->assertOk()
            ->assertJsonPath('data.name', 'Tanque gasolina')
            ->assertJsonPath('data.fuel_type', 'regular')
            ->assertJsonPath('data.capacity', '1000.000')
            ->assertJsonPath('data.min_stock', '0.000')
            ->assertJsonPath('data.is_active', false);
    }

    public function test_update_requires_is_active(): void
    {
        $tank = FuelTank::factory()->create();
        $body = $this->tankBody();
        unset($body['is_active']);

        $this->putJson("/api/fuel/tanks/{$tank->id}", $body)
            ->assertUnprocessable()
            ->assertJsonPath('error.details.0.field', 'is_active');
    }

    public function test_update_keeps_its_own_name_but_not_another_tanks(): void
    {
        $tank = FuelTank::factory()->create(['name' => 'Tanque principal']);
        FuelTank::factory()->create(['name' => 'Tanque de reserva']);

        $this->putJson("/api/fuel/tanks/{$tank->id}", $this->tankBody())->assertOk();

        $this->putJson("/api/fuel/tanks/{$tank->id}", $this->tankBody(['name' => 'Tanque de Reserva']))
            ->assertConflict()
            ->assertJsonPath('error.code', 'FUEL_TANK_NAME_TAKEN');
    }

    public function test_the_fuel_cannot_change_once_the_tank_has_movements(): void
    {
        $tank = FuelTank::factory()->create(['name' => 'Tanque principal']);
        $this->fill($tank, '10', '4');

        $this->putJson("/api/fuel/tanks/{$tank->id}", $this->tankBody(['fuel_type' => 'special']))
            ->assertConflict()
            ->assertJsonPath('error.code', 'TANK_FUEL_TYPE_LOCKED')
            ->assertJsonPath('error.details.0.field', 'fuel_type');

        $this->assertSame(FuelType::Diesel, $tank->fresh()->fuel_type);
        $this->putJson("/api/fuel/tanks/{$tank->id}", $this->tankBody(['fuel_type' => 'diesel', 'capacity' => '3000']))
            ->assertOk()
            ->assertJsonPath('data.capacity', '3000.000');
    }

    public function test_the_capacity_cannot_drop_below_the_stock(): void
    {
        $tank = FuelTank::factory()->create(['name' => 'Tanque principal']);
        $this->fill($tank, '1200', '4');

        $this->putJson("/api/fuel/tanks/{$tank->id}", $this->tankBody(['capacity' => '1199.999', 'min_stock' => 0]))
            ->assertUnprocessable()
            ->assertJsonPath('error.code', 'TANK_OVER_CAPACITY')
            ->assertJsonPath('error.details.0.field', 'capacity')
            ->assertJsonPath('error.details.0.stock', '1200.000');

        $this->putJson("/api/fuel/tanks/{$tank->id}", $this->tankBody(['capacity' => '1200', 'min_stock' => 0]))->assertOk();
    }

    public function test_update_responds_404_for_an_unknown_tank(): void
    {
        $this->putJson('/api/fuel/tanks/999999', $this->tankBody())
            ->assertNotFound()
            ->assertJsonPath('error.code', 'FUEL_TANK_NOT_FOUND');
    }

    // --- POST /api/fuel/tanks/{id}/entries ----------------------------------

    public function test_an_entry_responds_201_with_the_new_stock_and_average(): void
    {
        $tank = FuelTank::factory()->create(['capacity' => '2000']);
        $this->fill($tank, '1000', '3.8');

        $this->postJson("/api/fuel/tanks/{$tank->id}/entries", [
            'gallons' => '500',
            'unit_cost' => '4.1',
            'supplier' => '  Distribuidora del Sur ',
            'invoice_number' => 'F-001234',
        ])
            ->assertCreated()
            ->assertJsonPath('data.stock', '1500.000')
            ->assertJsonPath('data.average_cost', '3.9000')
            ->assertJsonPath('data.free_capacity', '500.000');

        $movement = $tank->movements()->latest('id')->first();
        $this->assertSame('Distribuidora del Sur', $movement->supplier);
        $this->assertSame('F-001234', $movement->invoice_number);
        $this->assertSame($this->admin->id, $movement->created_by);
    }

    public function test_an_entry_that_does_not_fit_responds_422_with_the_room_left(): void
    {
        $tank = FuelTank::factory()->create(['capacity' => '2000']);
        $this->fill($tank, '1800', '4');

        $this->postJson("/api/fuel/tanks/{$tank->id}/entries", ['gallons' => '200.5', 'unit_cost' => '4'])
            ->assertUnprocessable()
            ->assertJsonPath('error.code', 'TANK_OVER_CAPACITY')
            ->assertJsonPath('error.details.0.field', 'gallons')
            ->assertJsonPath('error.details.0.capacity', '2000.000')
            ->assertJsonPath('error.details.0.stock', '1800.000');

        $this->assertSame('1800.000', $tank->fresh()->stock);
    }

    public function test_an_entry_to_an_inactive_tank_responds_409(): void
    {
        $tank = FuelTank::factory()->inactive()->create();

        $this->postJson("/api/fuel/tanks/{$tank->id}/entries", ['gallons' => '10', 'unit_cost' => '4'])
            ->assertConflict()
            ->assertJsonPath('error.code', 'FUEL_TANK_INACTIVE');
    }

    public function test_an_entry_to_an_unknown_tank_responds_404(): void
    {
        $this->postJson('/api/fuel/tanks/999999/entries', ['gallons' => '10', 'unit_cost' => '4'])
            ->assertNotFound()
            ->assertJsonPath('error.code', 'FUEL_TANK_NOT_FOUND');
    }

    /**
     * @return array<string, array{array<string, mixed>, string, string}>
     */
    public static function invalidEntries(): array
    {
        return [
            'sin galones' => [['unit_cost' => '4'], 'gallons', 'El campo galones es obligatorio.'],
            'galones en cero' => [['gallons' => 0, 'unit_cost' => '4'], 'gallons', 'Los galones deben ser más que 0.'],
            'galones con 4 decimales' => [['gallons' => '10.0001', 'unit_cost' => '4'], 'gallons', 'Los galones pueden tener como máximo 3 decimales.'],
            'costo con 5 decimales' => [['gallons' => '10', 'unit_cost' => '4.00001'], 'unit_cost', 'El costo por galón puede tener como máximo 4 decimales.'],
            'costo negativo' => [['gallons' => '10', 'unit_cost' => -1], 'unit_cost', 'El campo costo por galón no puede ser menor que 0.'],
            'costo sobre el tope' => [['gallons' => '10', 'unit_cost' => '10000'], 'unit_cost', 'El campo costo por galón no puede ser mayor que 9999.9999.'],
            'factura muy larga' => [['gallons' => '10', 'unit_cost' => '4', 'invoice_number' => str_repeat('1', 51)], 'invoice_number', 'El campo número de factura no puede tener más de 50 caracteres.'],
        ];
    }

    /**
     * @param  array<string, mixed>  $body
     */
    #[DataProvider('invalidEntries')]
    public function test_an_entry_is_validated(array $body, string $field, string $message): void
    {
        $tank = FuelTank::factory()->create();

        $this->postJson("/api/fuel/tanks/{$tank->id}/entries", $body)
            ->assertUnprocessable()
            ->assertJsonPath('error.code', 'VALIDATION_ERROR')
            ->assertJsonPath('error.details.0.field', $field)
            ->assertJsonPath('error.details.0.message', $message);
    }

    // --- POST /api/fuel/tanks/{id}/adjustments ------------------------------

    public function test_an_adjustment_responds_201_and_a_matching_measurement_200(): void
    {
        $tank = FuelTank::factory()->create();
        $this->fill($tank, '1000', '3.8');

        $this->postJson("/api/fuel/tanks/{$tank->id}/adjustments", ['measured_stock' => '990.125', 'reason' => 'Medición con varilla'])
            ->assertCreated()
            ->assertJsonPath('data.stock', '990.125')
            ->assertJsonPath('data.average_cost', '3.8000');

        $this->postJson("/api/fuel/tanks/{$tank->id}/adjustments", ['measured_stock' => '990.125', 'reason' => 'Otra medición'])
            ->assertOk()
            ->assertJsonPath('data.stock', '990.125');

        $this->assertSame(2, $tank->movements()->count());
    }

    public function test_an_adjustment_needs_a_reason_and_a_valid_measurement(): void
    {
        $tank = FuelTank::factory()->create();

        $this->postJson("/api/fuel/tanks/{$tank->id}/adjustments", ['measured_stock' => '10', 'reason' => '   '])
            ->assertUnprocessable()
            ->assertJsonPath('error.details.0.field', 'reason')
            ->assertJsonPath('error.details.0.message', 'El campo motivo es obligatorio.');

        $this->postJson("/api/fuel/tanks/{$tank->id}/adjustments", ['measured_stock' => '10.0001', 'reason' => 'Medición'])
            ->assertUnprocessable()
            ->assertJsonPath('error.details.0.message', 'La existencia medida puede tener como máximo 3 decimales.');

        $this->postJson("/api/fuel/tanks/{$tank->id}/adjustments", ['measured_stock' => -1, 'reason' => 'Medición'])
            ->assertUnprocessable()
            ->assertJsonPath('error.details.0.field', 'measured_stock');
    }

    public function test_a_measurement_above_the_capacity_responds_422(): void
    {
        $tank = FuelTank::factory()->create(['capacity' => '2000']);

        $this->postJson("/api/fuel/tanks/{$tank->id}/adjustments", ['measured_stock' => '2000.5', 'reason' => 'Medición'])
            ->assertUnprocessable()
            ->assertJsonPath('error.code', 'TANK_OVER_CAPACITY')
            ->assertJsonPath('error.details.0.field', 'measured_stock');
    }

    // --- GET /api/fuel/tanks/{id}/movements ---------------------------------

    public function test_movements_list_from_newest_with_who_recorded_them(): void
    {
        $tank = FuelTank::factory()->create();
        $this->fill($tank, '1000', '3.8');
        $this->postJson("/api/fuel/tanks/{$tank->id}/adjustments", ['measured_stock' => '980.25', 'reason' => 'Medición']);

        $this->getJson("/api/fuel/tanks/{$tank->id}/movements")
            ->assertOk()
            ->assertJsonPath('meta.total', 2)
            ->assertJsonPath('data.0.type', 'adjustment')
            ->assertJsonPath('data.0.type_label', 'Ajuste')
            ->assertJsonPath('data.0.quantity', '-19.750')
            ->assertJsonPath('data.0.unit_cost', '3.8000')
            ->assertJsonPath('data.0.total', '-75.0500')
            ->assertJsonPath('data.0.stock_after', '980.250')
            ->assertJsonPath('data.0.average_cost_after', '3.8000')
            ->assertJsonPath('data.0.reason', 'Medición')
            ->assertJsonPath('data.0.creator.name', $this->admin->name)
            ->assertJsonPath('data.1.type', 'entry')
            ->assertJsonPath('data.1.total', '3800.0000');
    }

    public function test_movements_filter_by_type(): void
    {
        $tank = FuelTank::factory()->create();
        $this->fill($tank, '1000', '3.8');
        $this->fill($tank, '50', '3.9');
        $this->postJson("/api/fuel/tanks/{$tank->id}/adjustments", ['measured_stock' => '980', 'reason' => 'Medición']);

        $this->getJson("/api/fuel/tanks/{$tank->id}/movements?type=entry&per_page=1")
            ->assertOk()
            ->assertJsonPath('meta.total', 2)
            ->assertJsonPath('data.0.type', 'entry')
            ->assertJsonPath('data.0.quantity', '50.000');

        $this->getJson("/api/fuel/tanks/{$tank->id}/movements?type=dispatch")
            ->assertOk()
            ->assertJsonPath('meta.total', 0);
    }

    public function test_movements_reject_an_unknown_type(): void
    {
        $tank = FuelTank::factory()->create();

        $this->getJson("/api/fuel/tanks/{$tank->id}/movements?type=robo")
            ->assertUnprocessable()
            ->assertJsonPath('error.code', 'VALIDATION_ERROR')
            ->assertJsonPath('error.details.0.field', 'type');
    }

    public function test_movements_respond_404_for_an_unknown_tank(): void
    {
        $this->getJson('/api/fuel/tanks/999999/movements')->assertNotFound();
    }

    // --- Permisos -----------------------------------------------------------

    /**
     * @return array<string, array{Role, bool, bool}>
     */
    public static function roles(): array
    {
        return [
            'administrador' => [Role::Admin, true, true],
            'recepción' => [Role::Reception, false, false],
            'mecánico' => [Role::Mechanic, false, false],
            'encargado de inventario' => [Role::InventoryManager, false, true],
            'despachador' => [Role::FuelDispatcher, false, true],
        ];
    }

    #[DataProvider('roles')]
    public function test_only_fuel_manage_creates_and_edits_tanks(Role $role, bool $manages, bool $stocks): void
    {
        $this->actingAsRole($role);
        $tank = FuelTank::factory()->create(['name' => 'Tanque de reserva']);

        $store = $this->postJson('/api/fuel/tanks', $this->tankBody());
        $update = $this->putJson("/api/fuel/tanks/{$tank->id}", $this->tankBody(['name' => 'Tanque de reserva']));

        if ($manages) {
            $store->assertCreated();
            $update->assertOk();
        } else {
            $store->assertForbidden()->assertJsonPath('error.code', 'FORBIDDEN');
            $update->assertForbidden();
        }
    }

    #[DataProvider('roles')]
    public function test_only_fuel_stock_records_entries_and_adjustments(Role $role, bool $manages, bool $stocks): void
    {
        $this->actingAsRole($role);
        $tank = FuelTank::factory()->create();

        $entry = $this->postJson("/api/fuel/tanks/{$tank->id}/entries", ['gallons' => '100', 'unit_cost' => '4']);
        $adjustment = $this->postJson("/api/fuel/tanks/{$tank->id}/adjustments", ['measured_stock' => '90', 'reason' => 'Medición']);

        if ($stocks) {
            $entry->assertCreated();
            $adjustment->assertCreated();
        } else {
            $entry->assertForbidden()->assertJsonPath('error.code', 'FORBIDDEN');
            $adjustment->assertForbidden();
            $this->assertSame(0, $tank->movements()->count());
        }
    }

    #[DataProvider('roles')]
    public function test_only_fuel_view_reads_the_tanks(Role $role, bool $manages, bool $stocks): void
    {
        $this->actingAsRole($role);
        $tank = FuelTank::factory()->create();

        $status = in_array($role, [Role::Admin, Role::InventoryManager, Role::FuelDispatcher], true) ? 200 : 403;

        foreach (['/api/fuel/tanks', "/api/fuel/tanks/{$tank->id}", "/api/fuel/tanks/{$tank->id}/movements"] as $uri) {
            $this->getJson($uri)->assertStatus($status);
        }
    }

    public function test_only_fuel_costs_sees_the_money_of_a_tank(): void
    {
        $tank = FuelTank::factory()->create(['capacity' => '1000']);
        $entry = ['gallons' => '100', 'unit_cost' => '3.8'];

        $this->actingAsRole(Role::FuelDispatcher);
        $this->postJson("/api/fuel/tanks/{$tank->id}/entries", $entry)
            ->assertCreated()
            ->assertJsonPath('data.stock', '100.000')
            ->assertJsonPath('data.average_cost', null)
            ->assertJsonPath('data.stock_value', null);
        $this->getJson('/api/fuel/tanks')->assertJsonPath('data.0.average_cost', null);
        $this->getJson("/api/fuel/tanks/{$tank->id}/movements")
            ->assertJsonPath('data.0.unit_cost', null)
            ->assertJsonPath('data.0.total', null)
            ->assertJsonPath('data.0.average_cost_after', null);

        $this->actingAsRole(Role::InventoryManager);
        $this->getJson("/api/fuel/tanks/{$tank->id}")
            ->assertJsonPath('data.average_cost', '3.8000')
            ->assertJsonPath('data.stock_value', '380.0000');
        $this->getJson("/api/fuel/tanks/{$tank->id}/movements")->assertJsonPath('data.0.total', '380.0000');
    }

    public function test_the_tanks_require_a_session(): void
    {
        $this->app['auth']->forgetGuards();

        $this->getJson('/api/fuel/tanks')->assertUnauthorized();
    }
}
