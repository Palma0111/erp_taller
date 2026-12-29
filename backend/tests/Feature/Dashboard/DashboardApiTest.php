<?php

namespace Tests\Feature\Dashboard;

use App\Models\User;
use App\Modules\Auth\Enums\Role;
use App\Modules\Inventory\Models\Product;
use App\Modules\WorkOrders\Models\WorkOrder;
use App\Modules\WorkOrders\Models\WorkOrderItem;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Indicadores del Panel (Issue #57). El taller está en El Salvador (UTC−6,
 * sin horario de verano): el mes en curso se corta con esa hora, aunque la
 * base guarde en UTC.
 */
class DashboardApiTest extends TestCase
{
    use RefreshDatabase;

    private const TIMEZONE = 'America/El_Salvador';

    protected function setUp(): void
    {
        parent::setUp();

        config(['workshop.timezone' => self::TIMEZONE]);
        $this->travelTo($this->local('2026-12-15 10:00:00'));
        $this->actingAsUser();
    }

    /** Un momento escrito en la hora del taller. */
    private function local(string $moment): CarbonImmutable
    {
        return CarbonImmutable::parse($moment, self::TIMEZONE);
    }

    /**
     * Eloquent guarda la hora tal como viene, sin convertirla: las fechas de
     * las pruebas se pasan a UTC, como las guarda la aplicación.
     */
    private function utc(CarbonImmutable $moment): CarbonImmutable
    {
        return $moment->utc();
    }

    /** @return array<string, mixed> */
    private function dashboard(): array
    {
        return $this->getJson('/api/dashboard')->assertOk()->json('data');
    }

    private function deliveredAt(CarbonImmutable $moment, string ...$lineTotals): WorkOrder
    {
        $order = WorkOrder::factory()->delivered()->create(['delivered_at' => $this->utc($moment)]);

        foreach ($lineTotals as $total) {
            WorkOrderItem::factory()->labor()->for($order)->create(['quantity' => 1, 'unit_price' => $total]);
        }

        return $order;
    }

    public function test_without_data_every_indicator_is_zero(): void
    {
        $this->getJson('/api/dashboard')
            ->assertOk()
            ->assertExactJson(['data' => [
                'work_orders' => ['received' => 0, 'in_progress' => 0, 'completed' => 0, 'overdue' => 0],
                'delivered_this_month' => ['month' => '2026-12', 'count' => 0, 'total' => '0.00'],
                'low_stock_products' => 0,
                'fuel' => [
                    'low_stock_tanks' => 0,
                    'tanks' => [],
                    'today' => ['date' => '2026-12-15', 'dispatches' => 0, 'gallons' => '0.000', 'mine' => ['dispatches' => 0, 'gallons' => '0.000']],
                    'this_month' => ['from' => '2026-12-01', 'to' => '2026-12-15', 'dispatches' => 0, 'gallons' => '0.000', 'out_of_range_vehicles' => 0, 'unusual_readings' => 0],
                    'recent_dispatches' => [],
                    'fleet_sync' => ['status' => 'never', 'last_run_at' => null],
                ],
                'timezone' => self::TIMEZONE,
            ]]);
    }

    public function test_counts_open_and_completed_orders_by_status(): void
    {
        WorkOrder::factory()->count(3)->create();
        WorkOrder::factory()->count(2)->inProgress()->create();
        WorkOrder::factory()->completed()->create();
        // Entregadas y canceladas no se cuentan en ningún estado del Panel.
        WorkOrder::factory()->delivered()->create(['delivered_at' => now()->subYear()]);
        WorkOrder::factory()->cancelled()->create();

        $this->assertSame(
            ['received' => 3, 'in_progress' => 2, 'completed' => 1, 'overdue' => 0],
            $this->dashboard()['work_orders'],
        );
    }

    public function test_overdue_orders_have_a_past_promise_and_are_not_delivered_nor_cancelled(): void
    {
        $now = now();
        // Cuentan: recibida, en proceso y terminada con la promesa vencida.
        WorkOrder::factory()->create(['promised_at' => $now->copy()->subMinute()]);
        WorkOrder::factory()->inProgress()->create(['promised_at' => $now->copy()->subDays(2)]);
        WorkOrder::factory()->completed()->create(['promised_at' => $now->copy()->subDay()]);
        // No cuentan.
        WorkOrder::factory()->create(['promised_at' => $now->copy()]);
        WorkOrder::factory()->create(['promised_at' => $now->copy()->addMinute()]);
        WorkOrder::factory()->create(['promised_at' => null]);
        WorkOrder::factory()->delivered()->create(['promised_at' => $now->copy()->subDays(3), 'delivered_at' => $now->copy()->subYear()]);
        WorkOrder::factory()->cancelled()->create(['promised_at' => $now->copy()->subDays(3)]);

        $this->assertSame(3, $this->dashboard()['work_orders']['overdue']);
    }

    public function test_delivered_this_month_is_cut_at_midnight_in_the_workshop_timezone(): void
    {
        // En UTC ya es 1 de diciembre, pero en el taller sigue siendo noviembre.
        $this->deliveredAt($this->local('2026-11-30 23:59:59'), '1000.00');
        $this->deliveredAt($this->local('2026-12-01 00:00:00'), '100.00', '20.50');
        $this->deliveredAt($this->local('2026-12-31 23:59:59'), '3.25');
        $this->deliveredAt($this->local('2027-01-01 00:00:00'), '5000.00');

        $this->assertSame(
            ['month' => '2026-12', 'count' => 2, 'total' => '123.75'],
            $this->dashboard()['delivered_this_month'],
        );
    }

    public function test_the_current_month_follows_the_workshop_clock(): void
    {
        // 02:00 UTC del 1 de diciembre son las 20:00 del 30 de noviembre en el taller.
        $this->travelTo(CarbonImmutable::parse('2026-12-01 02:00:00', 'UTC'));
        $this->deliveredAt($this->local('2026-11-30 19:00:00'), '80.00');

        $this->assertSame(
            ['month' => '2026-11', 'count' => 1, 'total' => '80.00'],
            $this->dashboard()['delivered_this_month'],
        );
    }

    public function test_the_month_total_rounds_each_line_like_the_order_total(): void
    {
        // 1.5 × 0.33 = 0.495 → 0.50 por línea: 1.50, no 1.49 (redondear la suma).
        $order = WorkOrder::factory()->delivered()->create(['delivered_at' => now()->utc()]);
        WorkOrderItem::factory()->count(3)->part()->for($order)->create(['quantity' => '1.50', 'unit_price' => '0.33']);
        // Una entregada sin líneas cuenta, con total 0.
        WorkOrder::factory()->delivered()->create(['delivered_at' => now()->utc()]);

        $summary = $this->dashboard()['delivered_this_month'];

        $this->assertSame(2, $summary['count']);
        $this->assertSame('1.50', $summary['total']);
        $this->assertSame($order->fresh()->total(), $summary['total']);
    }

    public function test_cancelled_and_undelivered_orders_do_not_add_to_the_month(): void
    {
        $order = WorkOrder::factory()->cancelled()->create();
        WorkOrderItem::factory()->labor()->for($order)->create(['quantity' => 1, 'unit_price' => '50.00']);
        $completed = WorkOrder::factory()->completed()->create();
        WorkOrderItem::factory()->labor()->for($completed)->create(['quantity' => 1, 'unit_price' => '70.00']);

        $this->assertSame(
            ['month' => '2026-12', 'count' => 0, 'total' => '0.00'],
            $this->dashboard()['delivered_this_month'],
        );
    }

    public function test_low_stock_counts_active_products_at_or_below_their_minimum(): void
    {
        Product::factory()->create(['stock' => 2, 'min_stock' => 5]);
        Product::factory()->create(['stock' => 5, 'min_stock' => 5]);
        Product::factory()->create(['stock' => 6, 'min_stock' => 5]);
        Product::factory()->inactive()->create(['stock' => 0, 'min_stock' => 3]);

        $this->assertSame(2, $this->dashboard()['low_stock_products']);
    }

    public function test_low_stock_matches_the_filtered_product_list(): void
    {
        Product::factory()->create(['stock' => 1, 'min_stock' => 4]);
        Product::factory()->create(['stock' => 0, 'min_stock' => 0]);
        Product::factory()->create(['stock' => 9, 'min_stock' => 2]);
        Product::factory()->inactive()->create(['stock' => 0, 'min_stock' => 3]);

        $this->assertSame(
            $this->getJson('/api/products?low_stock=1')->assertOk()->json('meta.total'),
            $this->dashboard()['low_stock_products'],
        );
    }

    public function test_the_number_of_queries_does_not_grow_with_the_orders(): void
    {
        $few = $this->countQueries(1);
        $many = $this->countQueries(20);

        $this->assertSame($few, $many);
    }

    private function countQueries(int $orders): int
    {
        WorkOrder::factory()->count($orders)->inProgress()->create(['promised_at' => now()->subDay()]);
        WorkOrder::factory()->count($orders)->delivered()->create(['delivered_at' => now()->utc()])
            ->each(fn (WorkOrder $order) => WorkOrderItem::factory()->count(2)->for($order)->create());
        Product::factory()->count($orders)->create(['stock' => 0, 'min_stock' => 1]);

        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->getJson('/api/dashboard')->assertOk();
        $count = count(DB::getQueryLog());
        DB::disableQueryLog();

        return $count;
    }

    /**
     * @return array<string, array{Role}>
     */
    public static function roles(): array
    {
        return array_combine(
            array_map(fn (Role $role): string => $role->value, Role::cases()),
            array_map(fn (Role $role): array => [$role], Role::cases()),
        );
    }

    #[DataProvider('roles')]
    public function test_every_role_can_see_the_dashboard(Role $role): void
    {
        Sanctum::actingAs(User::factory()->role($role)->create());

        $this->getJson('/api/dashboard')->assertOk()->assertJsonPath('data.timezone', self::TIMEZONE);
    }

    /**
     * Rol => secciones que ve, y si ve el total en dinero de lo entregado.
     *
     * @return array<string, array{Role, list<string>, bool}>
     */
    public static function sectionsByRole(): array
    {
        $orders = ['work_orders', 'delivered_this_month'];

        return [
            'admin' => [Role::Admin, [...$orders, 'low_stock_products', 'fuel'], true],
            'recepción' => [Role::Reception, [...$orders, 'low_stock_products'], true],
            'mecánico' => [Role::Mechanic, $orders, false],
            'encargado de inventario' => [Role::InventoryManager, ['low_stock_products', 'fuel'], false],
            'despachador' => [Role::FuelDispatcher, ['fuel'], false],
        ];
    }

    /**
     * @param  list<string>  $sections
     */
    #[DataProvider('sectionsByRole')]
    public function test_each_role_only_gets_the_sections_of_its_modules(Role $role, array $sections, bool $seesTotal): void
    {
        $this->deliveredAt($this->local('2026-12-10 09:00:00'), '100.00');
        Sanctum::actingAs(User::factory()->role($role)->create());

        $data = $this->dashboard();

        foreach (['work_orders', 'delivered_this_month', 'low_stock_products', 'fuel'] as $section) {
            $this->assertSame(in_array($section, $sections, true), $data[$section] !== null, $section);
        }
        $this->assertSame($seesTotal ? '100.00' : null, $data['delivered_this_month']['total'] ?? null);
    }
}
