<?php

namespace App\Providers;

use App\Models\User;
use App\Modules\Auth\Enums\Permission;
use App\Modules\Fuel\Integrations\FakeFleetProvider;
use App\Modules\Fuel\Integrations\FleetProvider;
use App\Modules\Fuel\Support\FleetMockStore;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;
use InvalidArgumentException;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // Proveedor de la flota según FLEET_PROVIDER (config/fleet.php).
        $this->app->bind(FleetProvider::class, fn (): FleetProvider => match (config('fleet.provider')) {
            'fake' => new FakeFleetProvider(FleetMockStore::fromConfig()),
            default => throw new InvalidArgumentException(sprintf(
                'FLEET_PROVIDER «%s» no es válido. Por ahora el único valor es «fake».',
                (string) config('fleet.provider'),
            )),
        });
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Login: 5 intentos por minuto por correo e IP, para frenar el
        // adivinado de contraseñas sin bloquear a otros usuarios de la misma red.
        RateLimiter::for('login', fn (Request $request) => Limit::perMinute(5)->by(
            Str::lower((string) $request->input('email')).'|'.$request->ip(),
        ));

        // Un Gate por permiso; la matriz vive en Role::permissions().
        foreach (Permission::cases() as $permission) {
            Gate::define($permission->value, fn (User $user): bool => $user->hasPermission($permission));
        }
    }
}
