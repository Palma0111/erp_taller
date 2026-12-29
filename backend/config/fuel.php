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

    /*
    |--------------------------------------------------------------------------
    | Lecturas raras
    |--------------------------------------------------------------------------
    |
    | Un despacho vigente se marca para revisar si:
    | - el medidor de la bomba (final menos inicial) no da los galones, o la
    |   lectura inicial no sigue a la final del despacho anterior del mismo
    |   tanque, por más de meter_tolerance galones;
    | - el vehículo recorrió más de max_distance km desde su despacho
    |   anterior (o desde el del proveedor, en el primero): casi siempre, un kilometraje mal escrito.
    | Para corregirlo, se anula el mismo día y se vuelve a registrar.
    |
    | max_distance también se revisa al despachar: si el kilometraje sube más
    | que eso desde el último registrado (o el del proveedor, en el primer
    | despacho), hay que confirmarlo para guardarlo.
    |
    */

    'meter_tolerance' => (string) env('FUEL_METER_TOLERANCE', '0.100'),

    'max_distance' => (int) env('FUEL_MAX_DISTANCE', 1500),

];
