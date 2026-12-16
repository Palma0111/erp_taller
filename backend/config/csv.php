<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Separador de los CSV
    |--------------------------------------------------------------------------
    |
    | Excel separa las columnas con el separador de listas de la configuración
    | regional de Windows. En español (El Salvador) es el punto y coma; si los
    | archivos se abren con todo en una columna, usa la coma.
    |
    */

    'separator' => env('CSV_SEPARATOR', ';'),

];
