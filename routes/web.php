<?php

use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return response()->json([
        'app' => 'T-Quest API',
        'message' => 'Mobile API only. Auth: POST /api/auth/login, POST /api/auth/register',
    ]);
});
