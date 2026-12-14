<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Licenza esportazioni (inventario / statistiche)
    |--------------------------------------------------------------------------
    |
    | Le esportazioni sono utilizzabili solo se la licenza e' abilitata E
    | l'anno della licenza coincide con l'anno in corso. Si gestisce da
    | `.env` con il comando `./build.sh license`.
    |
    */

    'export' => [
        'enabled' => filter_var(env('EXPORT_LICENSE_ENABLED', false), FILTER_VALIDATE_BOOLEAN),
        'year' => (int) env('EXPORT_LICENSE_YEAR', date('Y')),
    ],

];
