<?php

namespace Database\Factories;

use App\Models\User;
use App\Modules\Fuel\Models\FleetVehicle;
use App\Modules\WorkOrders\Enums\WorkOrderStatus;
use App\Modules\WorkOrders\Models\WorkOrder;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<WorkOrder>
 */
class WorkOrderFactory extends Factory
{
    protected $model = WorkOrder::class;

    /** Problemas típicos que reporta el conductor al dejar el vehículo. */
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
     * Recibida, con el conductor actual del vehículo y un kilometraje de
     * entrada mayor o igual a su odómetro.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'fleet_vehicle_id' => FleetVehicle::factory(),
            'driver_id' => fn (array $attributes) => FleetVehicle::query()->findOrFail($attributes['fleet_vehicle_id'])->driver_id,
            'created_by' => User::factory(),
            'status' => WorkOrderStatus::Received,
            'mileage_in' => fn (array $attributes) => (FleetVehicle::query()->findOrFail($attributes['fleet_vehicle_id'])->odometer ?? 0)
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
