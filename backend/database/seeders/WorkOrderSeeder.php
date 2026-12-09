<?php

namespace Database\Seeders;

use App\Models\User;
use App\Modules\Vehicles\Models\Vehicle;
use App\Modules\WorkOrders\Enums\WorkOrderStatus;
use App\Modules\WorkOrders\Models\WorkOrder;
use App\Modules\WorkOrders\Models\WorkOrderItem;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;

/**
 * Órdenes de demostración en los 5 estados, sobre los vehículos del Sprint 1.
 *
 * Respeta las reglas del módulo: como mucho una OT abierta por vehículo, el
 * cliente es el dueño del vehículo y el kilometraje crece con el tiempo
 * hasta coincidir con el del vehículo. Las órdenes se atribuyen al primer
 * usuario existente; el seeder no crea usuarios.
 */
class WorkOrderSeeder extends Seeder
{
    /**
     * Historial de los primeros vehículos, de la orden más antigua a la más
     * reciente. Hay vehículos con historial y una orden abierta, y otros sin
     * órdenes, para probar el borrado.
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

        $vehicles = Vehicle::query()->orderBy('id')->limit(count(self::HISTORY))->get();

        foreach ($vehicles as $index => $vehicle) {
            $this->seedHistory($vehicle, self::HISTORY[$index], $creator);
        }
    }

    /**
     * @param  list<WorkOrderStatus>  $statuses
     */
    private function seedHistory(Vehicle $vehicle, array $statuses, User $creator): void
    {
        $visits = count($statuses);

        foreach ($statuses as $visit => $status) {
            $visitsAgo = $visits - 1 - $visit;
            $openedAt = now()->subDays($visitsAgo * self::DAYS_BETWEEN_VISITS + 1)->setTime(8, 30);

            $order = WorkOrder::factory()
                ->for($vehicle)
                ->for($creator, 'creator')
                ->create([
                    'client_id' => $vehicle->client_id,
                    'status' => $status,
                    // La última visita deja el kilometraje actual del vehículo.
                    'mileage_in' => max(0, $vehicle->mileage - $visitsAgo * self::KM_BETWEEN_VISITS),
                    'diagnosis' => $status === WorkOrderStatus::Received ? null : 'Revisado por el mecánico de turno.',
                    'promised_at' => $openedAt->copy()->addDay()->setTime(17, 0),
                    'created_at' => $openedAt,
                    'updated_at' => $openedAt,
                    ...$this->statusDates($status, $openedAt),
                ]);

            if ($status !== WorkOrderStatus::Cancelled) {
                WorkOrderItem::factory()->labor()->for($order)->create();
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
