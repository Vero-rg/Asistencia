<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Federal holidays API
    |--------------------------------------------------------------------------
    |
    | When the public holidays API is unavailable the application falls back to
    | the official Mexican Federal Labor Law (Ley Federal del Trabajo) rules.
    |
    */

    'api' => [
        'enabled' => env('HOLIDAYS_API_ENABLED', true),
        'url' => env('HOLIDAYS_API_URL', 'https://date.nager.at/api/v3/PublicHolidays'),
        'timeout' => (int) env('HOLIDAYS_API_TIMEOUT', 6),
    ],

];
