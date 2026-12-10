<?php

/*
| CORS: solo el frontend propio puede llamar a la API desde el navegador, y con
| credenciales, porque la sesión viaja en una cookie (Sanctum). Un origen "*"
| no es compatible con credenciales y abriría la API a cualquier sitio.
*/
return [

    'paths' => ['api/*', 'sanctum/csrf-cookie'],

    'allowed_methods' => ['*'],

    'allowed_origins' => [env('FRONTEND_URL', 'http://localhost:5173')],

    'allowed_origins_patterns' => [],

    'allowed_headers' => ['*'],

    'exposed_headers' => [],

    'max_age' => 0,

    'supports_credentials' => true,

];
