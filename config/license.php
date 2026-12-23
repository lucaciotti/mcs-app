<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Licenza esportazioni (inventario / statistiche)
    |--------------------------------------------------------------------------
    |
    | Le esportazioni sono consentite solo se la licenza e' abilitata E
    | l'esercizio esportato coincide con `year`. I pulsanti di export restano
    | sempre visibili: il blocco scatta solo al tentativo di esportare un
    | inventario di un esercizio diverso. Si gestisce da `.env` con il
    | comando `./build.sh license`.
    |
    */

    'export' => [
        'enabled' => filter_var(env('EXPORT_LICENSE_ENABLED', false), FILTER_VALIDATE_BOOLEAN),
        'year' => (int) env('EXPORT_LICENSE_YEAR', date('Y')),
    ],

];
