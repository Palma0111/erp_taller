<?php

namespace App\Modules\Settings\Services;

use App\Modules\Settings\Models\WorkshopSettings;
use App\Modules\Settings\Repositories\WorkshopSettingsRepository;
use Illuminate\Support\Facades\DB;

/**
 * Datos del taller. Recibe datos ya validados y normalizados. No se crean ni
 * se borran: la fila única existe desde la migración.
 */
class WorkshopSettingsService
{
    /** Todo lo que se reemplaza al guardar. */
    public const FIELDS = ['trade_name', 'legal_name', 'nit', 'nrc', 'economic_activity', 'address', 'phone', 'email'];

    public function __construct(private readonly WorkshopSettingsRepository $settings) {}

    public function get(): WorkshopSettings
    {
        return $this->settings->get();
    }

    /**
     * Reemplazo completo: un campo que no viene queda vacío.
     *
     * @param  array<string, mixed>  $data
     */
    public function update(array $data, int $userId): WorkshopSettings
    {
        DB::transaction(function () use ($data, $userId): void {
            $settings = $this->settings->getForUpdate();

            $attributes = ['updated_by' => $userId];
            foreach (self::FIELDS as $field) {
                $attributes[$field] = $data[$field] ?? null;
            }

            $this->settings->update($settings, $attributes);
        });

        return $this->settings->get();
    }
}
