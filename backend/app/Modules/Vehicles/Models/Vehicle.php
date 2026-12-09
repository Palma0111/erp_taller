<?php

namespace App\Modules\Vehicles\Models;

use App\Modules\Clients\Models\Client;
use App\Modules\Vehicles\Support\PlateNormalizer;
use App\Modules\WorkOrders\Models\WorkOrder;
use Database\Factories\VehicleFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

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

    /**
     * @return HasMany<WorkOrder, $this>
     */
    public function workOrders(): HasMany
    {
        return $this->hasMany(WorkOrder::class);
    }

    /**
     * La placa se guarda siempre normalizada, venga de la API, un seeder o Tinker.
     *
     * @return Attribute<string, string>
     */
    protected function plate(): Attribute
    {
        return Attribute::set(fn (string $value): string => PlateNormalizer::normalize($value));
    }

    /**
     * @return Attribute<?string, ?string>
     */
    protected function vin(): Attribute
    {
        return Attribute::set(fn (?string $value): ?string => $value === null ? null : mb_strtoupper(trim($value)));
    }
}
