<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Administrative account
    |--------------------------------------------------------------------------
    |
    | These values are used by the AdminUserSeeder to create (or update) the
    | user that can access the administrative dashboard.
    |
    */

    'name' => env('ADMIN_NAME', 'Administrador'),

    'email' => env('ADMIN_EMAIL', 'admin@asistencia.test'),

    'password' => env('ADMIN_PASSWORD', 'password'),

];
