<?php

namespace Tests\Feature\WorkOrders;

use App\Modules\WorkOrders\Models\WorkOrder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Listado de órdenes atrasadas (Issue #57): la lista a la que lleva la
 * tarjeta «Atrasadas» del Panel, con la misma regla.
 */
class WorkOrderOverdueFilterTest extends TestCase
{
    use RefreshDatabase;

    /** @var array<string, WorkOrder> */
    private array $orders;

    protected function setUp(): void
    {
        parent::setUp();

        $this->freezeTime();
        $this->actingAsUser();

        $this->orders = [
            'received_late' => WorkOrder::factory()->create(['promised_at' => now()->subMinute()]),
            'completed_late' => WorkOrder::factory()->completed()->create(['promised_at' => now()->subDay()]),
            'on_time' => WorkOrder::factory()->create(['promised_at' => now()->addDay()]),
            'due_now' => WorkOrder::factory()->create(['promised_at' => now()]),
            'no_promise' => WorkOrder::factory()->create(['promised_at' => null]),
            'delivered_late' => WorkOrder::factory()->delivered()->create(['promised_at' => now()->subDays(3)]),
            'cancelled_late' => WorkOrder::factory()->cancelled()->create(['promised_at' => now()->subDays(3)]),
        ];
    }

    /** @return list<int> */
    private function ids(string ...$keys): array
    {
        return collect($keys)->map(fn (string $key): int => $this->orders[$key]->id)->sortDesc()->values()->all();
    }

    public function test_lists_only_overdue_orders(): void
    {
        $this->getJson('/api/work-orders?overdue=1')
            ->assertOk()
            ->assertJsonPath('data.*.id', $this->ids('received_late', 'completed_late'))
            ->assertJsonPath('meta.total', 2);
    }

    public function test_combines_with_the_status_filter(): void
    {
        $this->getJson('/api/work-orders?overdue=1&status=completed')
            ->assertOk()
            ->assertJsonPath('data.*.id', $this->ids('completed_late'));
    }

    public function test_matches_the_dashboard_count(): void
    {
        $this->assertSame(
            $this->getJson('/api/work-orders?overdue=1')->json('meta.total'),
            $this->getJson('/api/dashboard')->json('data.work_orders.overdue'),
        );
    }

    public function test_overdue_false_lists_every_order(): void
    {
        $this->getJson('/api/work-orders?overdue=0')->assertOk()->assertJsonPath('meta.total', 7);
    }

    public function test_rejects_a_non_boolean_value(): void
    {
        $this->getJson('/api/work-orders?overdue=tal-vez')
            ->assertUnprocessable()
            ->assertJsonPath('error.code', 'VALIDATION_ERROR')
            ->assertJsonPath('error.details.0.field', 'overdue');
    }
}
