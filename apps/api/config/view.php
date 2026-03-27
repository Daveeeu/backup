<?php

return [

    /*
    |--------------------------------------------------------------------------
    | View Storage Paths
    |--------------------------------------------------------------------------
    |
    | The operator console is rendered by Angular, but Laravel still needs
    | Blade view paths for framework-owned mail notifications such as email
    | verification and password reset messages.
    |
    */

    'paths' => [
        resource_path('views'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Compiled View Path
    |--------------------------------------------------------------------------
    |
    | Keep the compiled path explicit so API-only production images still
    | have a valid Blade cache target when notifications are rendered.
    |
    */

    'compiled' => env(
        'VIEW_COMPILED_PATH',
        storage_path('framework/views'),
    ),

];
