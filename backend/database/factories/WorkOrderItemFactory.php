<?php

namespace Database\Factories;

use App\Modules\WorkOrders\Enums\WorkOrderItemType;
use App\Modules\WorkOrders\Models\WorkOrder;
use App\Modules\WorkOrders\Models\WorkOrderItem;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<WorkOrderItem>
 */
class WorkOrderItemFactory extends Factory
{
    protected $model = WorkOrderItem::class;

    private const LABOR = [
        'Diagnóstico general',
        'Cambio de pastillas de freno',
        'Cambio de aceite',
        'Alineación y balanceo',
        'Limpieza de inyectores',
    ];

    private const PARTS = [
        'Pastillas de freno delanteras',
        'Aceite sintético 5W-30 (litro)',
        'Filtro de aceite',
        'Filtro de aire',
        'Bujía',
    ];

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'work_order_id' => WorkOrder::factory(),
            ...(fake()->boolean() ? $this->laborValues() : $this->partValues()),
        ];
    }

    public function labor(): static
    {
        return $this->state(fn () => $this->laborValues());
    }

    public function part(): static
    {
        return $this->state(fn () => $this->partValues());
    }

    /**
     * Sin work_order_id: los estados se aplican después de for(), y lo pisarían.
     *
     * @return array<string, mixed>
     */
    private function laborValues(): array
    {
        return [
            'type' => WorkOrderItemType::Labor,
            'description' => fake()->randomElement(self::LABOR),
            // Horas, en cuartos de hora.
            'quantity' => fake()->numberBetween(1, 16) * 0.25,
            'unit_price' => fake()->randomElement([15, 20, 25, 30]),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function partValues(): array
    {
        return [
            'type' => WorkOrderItemType::Part,
            'description' => fake()->randomElement(self::PARTS),
            'quantity' => fake()->numberBetween(1, 6),
            'unit_price' => fake()->randomFloat(2, 3, 120),
        ];
    }
}
