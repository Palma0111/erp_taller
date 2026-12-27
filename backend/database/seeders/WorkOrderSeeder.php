<?php

namespace Database\Seeders;

use App\Models\User;
use App\Modules\Fuel\Models\FleetVehicle;
use App\Modules\WorkOrders\Enums\WorkOrderStatus;
use App\Modules\WorkOrders\Models\WorkOrder;
use App\Modules\WorkOrders\Models\WorkOrderItem;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;

/**
 * Órdenes de demostración en los 5 estados, sobre los vehículos activos de la
 * flota (FleetSeeder).
 *
 * Respeta las reglas del módulo: como mucho una OT abierta por vehículo, el
 * conductor es el que tiene asignado y el kilometraje crece con el tiempo
 * hasta coincidir con el odómetro, o con 50,000 km si el vehículo no lo trae.
 * Las órdenes se atribuyen al primer usuario existente; el seeder no crea
 * usuarios.
 */
class WorkOrderSeeder extends Seeder
{
    /**
     * Historial de los primeros vehículos, de la orden más antigua a la más
     * reciente. Hay vehículos con historial y una orden abierta, y otros sin
     * órdenes.
     */
    private const HISTORY = [
        [WorkOrderStatus::Delivered, WorkOrderStatus::Received],
        [WorkOrderStatus::InProgress],
        [WorkOrderStatus::Completed],
        [WorkOrderStatus::Cancelled],
        [WorkOrderStatus::Delivered, WorkOrderStatus::Delivered],
        [WorkOrderStatus::Received],
        [WorkOrderStatus::Cancelled, WorkOrderStatus::InProgress],
    ];

    /** Kilómetros entre una visita y la siguiente. */
    private const KM_BETWEEN_VISITS = 5_000;

    /** Días entre una visita y la siguiente. */
    private const DAYS_BETWEEN_VISITS = 90;

    /** Kilometraje de la última visita si el vehículo no trae odómetro. */
    private const DEFAULT_MILEAGE = 50_000;

    public function run(): void
    {
        $creator = User::query()->orderBy('id')->first();
        if ($creator === null) {
            $this->command?->warn('WorkOrderSeeder: no hay usuarios. Crea uno con `php artisan users:create` y vuelve a ejecutarlo.');

            return;
        }

        if (WorkOrder::query()->exists()) {
            $this->command?->warn('WorkOrderSeeder: ya hay órdenes de trabajo; no se agregan más.');

            return;
        }

        $vehicles = FleetVehicle::query()->where('is_active', true)->orderBy('id')->limit(count(self::HISTORY))->get();
        if ($vehicles->isEmpty()) {
            $this->command?->warn('WorkOrderSeeder: no hay vehículos activos en la flota. Sincronízala con `php artisan fleet:sync` y vuelve a ejecutarlo.');

            return;
        }

        foreach ($vehicles as $index => $vehicle) {
            $this->seedHistory($vehicle, self::HISTORY[$index], $creator);
        }
    }

    /**
     * @param  list<WorkOrderStatus>  $statuses
     */
    private function seedHistory(FleetVehicle $vehicle, array $statuses, User $creator): void
    {
        $visits = count($statuses);
        $lastMileage = $vehicle->odometer ?? self::DEFAULT_MILEAGE;

        foreach ($statuses as $visit => $status) {
            $visitsAgo = $visits - 1 - $visit;
            $openedAt = now()->subDays($visitsAgo * self::DAYS_BETWEEN_VISITS + 1)->setTime(8, 30);

            $order = WorkOrder::factory()
                ->for($vehicle, 'vehicle')
                ->for($creator, 'creator')
                ->create([
                    'driver_id' => $vehicle->driver_id,
                    'status' => $status,
                    // La última visita deja el kilometraje actual del vehículo.
                    'mileage_in' => max(0, $lastMileage - $visitsAgo * self::KM_BETWEEN_VISITS),
                    'diagnosis' => $status === WorkOrderStatus::Received ? null : 'Revisado por el mecánico de turno.',
                    'promised_at' => $openedAt->copy()->addDay()->setTime(17, 0),
                    'created_at' => $openedAt,
                    'updated_at' => $openedAt,
                    ...$this->statusDates($status, $openedAt),
                ]);

            if ($status !== WorkOrderStatus::Cancelled) {
                WorkOrderItem::factory()->part()->count(($order->id % 3) + 1)->for($order)->create();
            }
        }
    }

    /**
     * Fechas de cada estado alcanzado, en el orden en que ocurrieron.
     *
     * @return array<string, Carbon|null>
     */
    private function statusDates(WorkOrderStatus $status, Carbon $openedAt): array
    {
        $dates = [
            'started_at' => null,
            'completed_at' => null,
            'delivered_at' => null,
            'cancelled_at' => null,
        ];

        if ($status === WorkOrderStatus::Cancelled) {
            $dates['cancelled_at'] = $openedAt->copy()->addHours(2);

            return $dates;
        }

        if ($status !== WorkOrderStatus::Received) {
            $dates['started_at'] = $openedAt->copy()->addHour();
        }

        if ($status === WorkOrderStatus::Completed || $status === WorkOrderStatus::Delivered) {
            $dates['completed_at'] = $openedAt->copy()->addDay()->setTime(15, 0);
        }

        if ($status === WorkOrderStatus::Delivered) {
            $dates['delivered_at'] = $openedAt->copy()->addDay()->setTime(17, 30);
        }

        return $dates;
    }
}
