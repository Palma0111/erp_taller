<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Proveedor de la flota
    |--------------------------------------------------------------------------
    |
    | De dónde salen los vehículos de la flota y los conductores. Por ahora el
    | único valor es «fake»: un proveedor simulado que lee archivos JSON. El
    | proveedor de la API real se agregará cuando exista su documentación.
    |
    */

    'provider' => env('FLEET_PROVIDER', 'fake'),

    /*
    |--------------------------------------------------------------------------
    | Proveedor simulado
    |--------------------------------------------------------------------------
    |
    | path: carpeta con los JSON que lee el proveedor y que cambia el comando
    | fleet:mock. seed_path: los datos iniciales, guardados en el repositorio;
    | fleet:mock reiniciar los copia a path.
    |
    */

    'fake' => [
        'path' => env('FLEET_MOCK_PATH', storage_path('app/fleet-mock')),
        'seed_path' => database_path('data/fleet-mock'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Sincronización atrasada
    |--------------------------------------------------------------------------
    |
    | Horas desde la última sincronización a partir de las cuales el Panel
    | avisa. Corre cada hora: con 3, una falla aislada no se confunde con que
    | la tarea programada esté detenida.
    |
    */

    'stale_after_hours' => 3,

];
