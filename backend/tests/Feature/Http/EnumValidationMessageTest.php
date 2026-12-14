<?php

namespace Tests\Feature\Http;

use App\Modules\WorkOrders\Models\WorkOrder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Un valor fuera de un enum también se explica en español (Issue #53): la
 * regla Rule::enum() busca su mensaje por el nombre de su clase.
 */
class EnumValidationMessageTest extends TestCase
{
    use RefreshDatabase;

    public function test_an_unknown_work_order_status_is_explained_in_spanish(): void
    {
        $this->actingAsUser();
        $order = WorkOrder::factory()->create();

        $this->postJson("/api/work-orders/{$order->id}/status", ['status' => 'pausada'])
            ->assertUnprocessable()
            ->assertJsonPath('error.details.0.field', 'status')
            ->assertJsonPath('error.details.0.message', 'El valor del campo estado no es válido.');
    }
}
