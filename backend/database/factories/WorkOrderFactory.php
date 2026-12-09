<?php

namespace Database\Factories;

use App\Models\User;
use App\Modules\Vehicles\Models\Vehicle;
use App\Modules\WorkOrders\Enums\WorkOrderStatus;
use App\Modules\WorkOrders\Models\WorkOrder;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<WorkOrder>
 */
class WorkOrderFactory extends Factory
{
    protected $model = WorkOrder::class;

    /** Problemas típicos que reporta un cliente al dejar el vehículo. */
    private const ISSUES = [
        'Ruido al frenar.',
        'Testigo de motor encendido.',
        'El aire acondicionado no enfría.',
        'Mantenimiento de 50,000 km.',
        'Vibración en el volante a más de 80 km/h.',
        'Cambio de aceite y filtros.',
        'Pierde potencia en subidas.',
        'Fuga de aceite debajo del motor.',
    ];

    /**
     * Recibida, con el cliente actual del vehículo y un kilometraje de entrada
     * mayor o igual al registrado.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'vehicle_id' => Vehicle::factory(),
            'client_id' => fn (array $attributes) => Vehicle::query()->findOrFail($attributes['vehicle_id'])->client_id,
            'created_by' => User::factory(),
            'status' => WorkOrderStatus::Received,
            'mileage_in' => fn (array $attributes) => Vehicle::query()->findOrFail($attributes['vehicle_id'])->mileage
                + fake()->numberBetween(0, 500),
            'reported_issue' => fake()->randomElement(self::ISSUES),
            'diagnosis' => null,
            'notes' => null,
            'promised_at' => null,
        ];
    }

    public function inProgress(): static
    {
        return $this->state(fn () => [
            'status' => WorkOrderStatus::InProgress,
            'diagnosis' => 'Pastillas delanteras gastadas.',
            'promised_at' => now()->addDays(2),
            'started_at' => now(),
        ]);
    }

    public function completed(): static
    {
        return $this->inProgress()->state(fn () => [
            'status' => WorkOrderStatus::Completed,
            'completed_at' => now(),
        ]);
    }

    public function delivered(): static
    {
        return $this->completed()->state(fn () => [
            'status' => WorkOrderStatus::Delivered,
            'delivered_at' => now(),
        ]);
    }

    public function cancelled(): static
    {
        return $this->state(fn () => [
            'status' => WorkOrderStatus::Cancelled,
            'cancelled_at' => now(),
        ]);
    }
}
