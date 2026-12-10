<?php

namespace Tests\Feature\WorkOrders;

use App\Models\User;
use App\Modules\Auth\Enums\Role;
use App\Modules\WorkOrders\Models\WorkOrder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * Lo que el mecánico puede hacer con una orden (Issue #52): editar el
 * diagnóstico y las notas, e iniciarla y terminarla. Nada más.
 */
class WorkOrderRolePermissionsTest extends TestCase
{
    use RefreshDatabase;

    private WorkOrder $order;

    protected function setUp(): void
    {
        parent::setUp();

        Sanctum::actingAs(User::factory()->role(Role::Mechanic)->create());

        $this->order = WorkOrder::factory()->create([
            'reported_issue' => 'Ruido al frenar.',
            'diagnosis' => null,
            'notes' => null,
            'promised_at' => '2026-12-20 15:30:00',
        ]);
    }

    /**
     * La orden completa, como la envía el frontend, con los cambios dados.
     *
     * @param  array<string, mixed>  $changes
     */
    private function update(array $changes = []): TestResponse
    {
        return $this->putJson("/api/work-orders/{$this->order->id}", [
            'reported_issue' => 'Ruido al frenar.',
            'diagnosis' => 'Pastillas gastadas.',
            'notes' => 'Revisar discos.',
            'promised_at' => '2026-12-20T15:30:00.000Z',
            ...$changes,
        ]);
    }

    public function test_mechanic_updates_the_diagnosis_and_notes(): void
    {
        $this->update()
            ->assertOk()
            ->assertJsonPath('data.diagnosis', 'Pastillas gastadas.')
            ->assertJsonPath('data.notes', 'Revisar discos.');

        $this->order->refresh();
        $this->assertSame('Ruido al frenar.', $this->order->reported_issue);
        $this->assertSame('2026-12-20 15:30:00', $this->order->promised_at?->format('Y-m-d H:i:s'));
    }

    public function test_promised_date_is_compared_to_the_minute(): void
    {
        $this->order->update(['promised_at' => '2026-12-20 15:30:42']);

        $this->update()->assertOk();

        $this->assertSame('2026-12-20 15:30:42', $this->order->refresh()->promised_at?->format('Y-m-d H:i:s'));
    }

    public function test_mechanic_cannot_change_the_reported_issue(): void
    {
        $this->update(['reported_issue' => 'Otra falla.'])
            ->assertForbidden()
            ->assertExactJson([
                'error' => [
                    'code' => 'FORBIDDEN',
                    'message' => 'Solo puedes cambiar el diagnóstico y las notas.',
                    'details' => [
                        ['field' => 'reported_issue', 'message' => 'No tienes permiso para cambiar este campo.'],
                    ],
                ],
            ]);

        $this->assertNull($this->order->refresh()->diagnosis);
    }

    public function test_mechanic_cannot_change_or_remove_the_promised_date(): void
    {
        $this->update(['promised_at' => '2026-12-21T15:30:00.000Z'])
            ->assertForbidden()
            ->assertJsonPath('error.details.0.field', 'promised_at');

        $this->update(['promised_at' => null])
            ->assertForbidden()
            ->assertJsonPath('error.details.0.field', 'promised_at');

        $this->assertNull($this->order->refresh()->diagnosis);
    }

    public function test_mechanic_cannot_set_a_promised_date_on_an_order_without_one(): void
    {
        $this->order->update(['promised_at' => null]);

        $this->update(['promised_at' => null])->assertOk();
        $this->update(['promised_at' => '2026-12-21T10:00:00.000Z'])
            ->assertForbidden()
            ->assertJsonPath('error.details.0.field', 'promised_at');
    }

    public function test_every_forbidden_field_is_reported(): void
    {
        $this->update(['reported_issue' => 'Otra falla.', 'promised_at' => null])
            ->assertForbidden()
            ->assertJsonPath('error.details.0.field', 'reported_issue')
            ->assertJsonPath('error.details.1.field', 'promised_at');
    }

    public function test_a_closed_order_is_still_rejected_as_closed(): void
    {
        $this->order->update(['status' => 'delivered']);

        $this->update()->assertConflict()->assertJsonPath('error.code', 'WORK_ORDER_CLOSED');
    }

    public function test_mechanic_starts_and_completes_the_order(): void
    {
        $this->postJson("/api/work-orders/{$this->order->id}/status", ['status' => 'in_progress'])
            ->assertOk()
            ->assertJsonPath('data.status', 'in_progress');

        $this->postJson("/api/work-orders/{$this->order->id}/status", ['status' => 'completed'])
            ->assertOk()
            ->assertJsonPath('data.status', 'completed');
    }

    public function test_mechanic_cannot_cancel_or_deliver(): void
    {
        $this->postJson("/api/work-orders/{$this->order->id}/status", ['status' => 'cancelled'])
            ->assertForbidden();

        $this->order->update(['status' => 'completed']);
        $this->postJson("/api/work-orders/{$this->order->id}/status", ['status' => 'delivered'])
            ->assertForbidden();

        $this->assertSame('completed', $this->order->refresh()->status->value);
    }

    public function test_reception_still_edits_every_field(): void
    {
        Sanctum::actingAs(User::factory()->role(Role::Reception)->create());

        $this->update(['reported_issue' => 'Otra falla.', 'promised_at' => null])
            ->assertOk()
            ->assertJsonPath('data.reported_issue', 'Otra falla.')
            ->assertJsonPath('data.promised_at', null);
    }
}
