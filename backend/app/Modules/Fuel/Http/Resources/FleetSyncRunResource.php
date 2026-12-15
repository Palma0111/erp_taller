<?php

namespace App\Modules\Fuel\Http\Resources;

use App\Modules\Fuel\Models\FleetSyncRun;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Una sincronización de la bitácora. summary trae, por vehículos y
 * conductores, cuántos se crearon, actualizaron, reactivaron, desactivaron u
 * omitieron; es null si falló. skipped lista los omitidos con sus problemas.
 *
 * @mixin FleetSyncRun
 */
class FleetSyncRunResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'trigger' => $this->trigger->value,
            'trigger_label' => $this->trigger->label(),
            'triggered_by' => $this->whenLoaded('triggeredBy', fn () => $this->triggeredBy === null ? null : [
                'id' => $this->triggeredBy->id,
                'name' => $this->triggeredBy->name,
            ]),
            'status' => $this->status->value,
            'status_label' => $this->status->label(),
            'started_at' => $this->started_at?->toIso8601String(),
            'finished_at' => $this->finished_at?->toIso8601String(),
            'summary' => $this->summary,
            'skipped' => $this->skipped ?? [],
            'error' => $this->error,
        ];
    }
}
