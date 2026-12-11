<?php

namespace App\Modules\Settings\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Datos del taller. Hay una sola fila, con id 1 (WorkshopSettingsRepository).
 *
 * @property string|null $trade_name
 * @property int|null $updated_by
 */
#[Table('workshop_settings')]
#[Fillable(['trade_name', 'legal_name', 'nit', 'nrc', 'economic_activity', 'address', 'phone', 'email', 'updated_by'])]
class WorkshopSettings extends Model
{
    /**
     * @return BelongsTo<User, $this>
     */
    public function editor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    /** Configurado: ya tiene nombre comercial. */
    public function isConfigured(): bool
    {
        return $this->trade_name !== null && $this->trade_name !== '';
    }
}
