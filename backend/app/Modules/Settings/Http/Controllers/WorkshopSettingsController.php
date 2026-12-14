<?php

namespace App\Modules\Settings\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Settings\Http\Requests\UpdateWorkshopSettingsRequest;
use App\Modules\Settings\Http\Resources\WorkshopSettingsResource;
use App\Modules\Settings\Services\WorkshopSettingsService;

/**
 * Datos del taller: todos los leen; solo el administrador los cambia.
 */
class WorkshopSettingsController extends Controller
{
    public function __construct(private readonly WorkshopSettingsService $settings) {}

    public function show(): WorkshopSettingsResource
    {
        return WorkshopSettingsResource::make($this->settings->get());
    }

    public function update(UpdateWorkshopSettingsRequest $request): WorkshopSettingsResource
    {
        return WorkshopSettingsResource::make($this->settings->update($request->validated(), $request->user()->id));
    }
}
