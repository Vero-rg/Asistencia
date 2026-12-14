<?php

use Laravel\Jetstream\Features;

return [

    /*
    |--------------------------------------------------------------------------
    | Jetstream Stack
    |--------------------------------------------------------------------------
    |
    | This configuration value informs Jetstream which "stack" you selected
    | when installing the package. This is the stack that will be used for
    | the profile management and authentication views of your application.
    |
    */

    'stack' => 'livewire',

    /*
    |--------------------------------------------------------------------------
    | Jetstream Middleware
    |--------------------------------------------------------------------------
    */

    'middleware' => ['web'],

    /*
    |--------------------------------------------------------------------------
    | Jetstream Features
    |--------------------------------------------------------------------------
    |
    | Some of the Jetstream features are optional and may be disabled here.
    | Registration and account deletion are intentionally disabled because
    | the attendance system is administrated by an internal team.
    |
    */

    'features' => [
        Features::profilePhotos(),
    ],

    /*
    |--------------------------------------------------------------------------
    | Profile Photo Disk
    |--------------------------------------------------------------------------
    |
    | This configuration value determines the default disk that will be used
    | when storing profile photos for your application's users.
    |
    */

    'profile_photo_disk' => 'public',

];
