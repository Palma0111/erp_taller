<?php

namespace App\Modules\Settings\Repositories;

use App\Modules\Settings\Models\WorkshopSettings;
use Illuminate\Support\Facades\DB;

/**
 * Acceso a la fila única de los datos del taller, siempre con id 1.
 *
 * La crea la migración. Si faltara (una tabla vaciada a mano), se vuelve a
 * crear vacía: insertOrIgnore con el id fijo no duplica la fila aunque dos
 * peticiones lleguen a la vez.
 */
class WorkshopSettingsRepository
{
    public const ID = 1;

    /** La fila, con quién la cambió. */
    public function get(): WorkshopSettings
    {
        $this->ensureRowExists();

        return WorkshopSettings::query()->with('editor')->findOrFail(self::ID);
    }

    public function getForUpdate(): WorkshopSettings
    {
        $this->ensureRowExists();

        return WorkshopSettings::query()->lockForUpdate()->findOrFail(self::ID);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function update(WorkshopSettings $settings, array $attributes): WorkshopSettings
    {
        $settings->fill($attributes)->save();

        return $settings;
    }

    private function ensureRowExists(): void
    {
        if (WorkshopSettings::query()->whereKey(self::ID)->exists()) {
            return;
        }

        DB::table('workshop_settings')->insertOrIgnore([
            'id' => self::ID,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }
}
