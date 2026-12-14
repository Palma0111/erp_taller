<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Zona horaria del taller
    |--------------------------------------------------------------------------
    |
    | Define qué es «hoy» y «este mes» en los indicadores del Panel. La base
    | de datos y la API siguen en UTC (app.timezone); solo los cortes por
    | fecha se calculan con esta zona.
    |
    */

    'timezone' => env('WORKSHOP_TIMEZONE', 'America/El_Salvador'),

];
