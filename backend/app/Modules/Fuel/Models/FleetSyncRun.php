<?php

namespace App\Modules\Fuel\Models;

use App\Models\User;
use App\Modules\Fuel\Enums\FleetSyncStatus;
use App\Modules\Fuel\Enums\FleetSyncTrigger;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Una corrida de la sincronización de la flota, con su resultado.
 *
 * summary: ['vehicles' => [...], 'drivers' => [...]], cada uno con created,
 * updated, reactivated, deactivated y skipped. skipped: lista de
 * ['type' => vehicle|driver, 'external_id' => ?string, 'problems' => list<string>].
 */
#[Fillable(['trigger', 'triggered_by', 'status', 'started_at', 'finished_at', 'summary', 'skipped', 'error'])]
class FleetSyncRun extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'trigger' => FleetSyncTrigger::class,
            'status' => FleetSyncStatus::class,
            'started_at' => 'datetime',
            'finished_at' => 'datetime',
            'summary' => 'array',
            'skipped' => 'array',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function triggeredBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'triggered_by');
    }
}
