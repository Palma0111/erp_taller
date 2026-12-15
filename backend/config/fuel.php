<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Tolerancia del rendimiento
    |--------------------------------------------------------------------------
    |
    | Porcentaje alrededor del rendimiento esperado de un vehículo (km por
    | galón) dentro del cual un despacho se considera normal. Fuera de ese
    | rango el despacho se guarda igual, pero la respuesta trae un aviso.
    |
    */

    'efficiency_tolerance' => (int) env('FUEL_EFFICIENCY_TOLERANCE', 20),

];
