<?php

use Illuminate\Support\Facades\Route;

// The API has no HTML pages. The Next.js app (apps/web) is the user interface.
Route::get('/', fn () => response()->json([
    'name' => config('app.name'),
    'api' => url('/api/v1'),
    'health' => url('/api/v1/health'),
]));
