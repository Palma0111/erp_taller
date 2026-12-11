<?php

namespace App\Modules\Settings\Http\Resources;

use App\Modules\Settings\Models\WorkshopSettings;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Datos del taller. NIT y NRC van solo con dígitos; la interfaz les da formato.
 *
 * @mixin WorkshopSettings
 */
class WorkshopSettingsResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'trade_name' => $this->trade_name,
            'legal_name' => $this->legal_name,
            'nit' => $this->nit,
            'nrc' => $this->nrc,
            'economic_activity' => $this->economic_activity,
            'address' => $this->address,
            'phone' => $this->phone,
            'email' => $this->email,
            'configured' => $this->isConfigured(),
            'updated_at' => $this->updated_at?->toIso8601String(),
            'updated_by' => $this->editor === null ? null : [
                'id' => $this->editor->id,
                'name' => $this->editor->name,
            ],
        ];
    }
}
