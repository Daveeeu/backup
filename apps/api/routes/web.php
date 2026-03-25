<?php

use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return response()->json([
        'name' => config('app.name'),
        'service' => 'api',
        'status' => 'ok',
        'docs' => [
            'health' => url('/api/v1/health'),
            'meta' => url('/api/v1/meta'),
        ],
    ]);
});
