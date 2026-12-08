<?php

namespace App\Modules\Vehicles\Models;

use App\Modules\Clients\Models\Client;
use Database\Factories\VehicleFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Vehículo de un cliente. La placa se identifica de forma única.
 */
#[Fillable(['client_id', 'plate', 'brand', 'model', 'color', 'year', 'mileage', 'vin'])]
#[UseFactory(VehicleFactory::class)]
class Vehicle extends Model
{
    /** @use HasFactory<VehicleFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'client_id' => 'integer',
            'year' => 'integer',
            'mileage' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<Client, $this>
     */
    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }
}
