<?php

namespace App\Modules\Vehicles\Http\Requests;

/**
 * PUT reemplaza el recurso completo: aplica las mismas reglas que la creación
 * y, si no se envía el VIN, queda vacío (null).
 */
class UpdateVehicleRequest extends StoreVehicleRequest
{
    protected function prepareForValidation(): void
    {
        if (! $this->has('vin')) {
            $this->merge(['vin' => null]);
        }

        parent::prepareForValidation();
    }
}
