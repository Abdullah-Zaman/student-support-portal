<?php

return [

    /*
    |--------------------------------------------------------------------------
    | View Storage Paths
    |--------------------------------------------------------------------------
    |
    | Most templating systems load templates from disk. Here you may specify
    | an array of paths that should be checked for your views. Of course
    | the usual Laravel view path has already been registered for you.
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
    | This option determines where all the compiled Blade templates will be
    | stored for your application. Typically, this is within the storage
    | directory. However, as usual, you are free to change this value.
    |
    */

    'compiled' => env(
        'VIEW_COMPILED_PATH',
        realpath(storage_path('framework/views'))
    ),

    /*
    |--------------------------------------------------------------------------
    | Check Compiled View Timestamps
    |--------------------------------------------------------------------------
    |
    | Off in production. Every deploy runs `php artisan view:cache`, which
    | compiles every view up front. Left on, a view whose source file is
    | newer than its compiled copy makes the web server touch() that compiled
    | file, and that fails with "Operation not permitted" (a 500) when the
    | deploy user, not the web server user, owns it.
    |
    */

    'check_cache_timestamps' => (bool) env('VIEW_CHECK_COMPILED_TIMESTAMPS', env('APP_ENV') !== 'production'),

];
