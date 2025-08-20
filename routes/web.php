<?php

use App\Http\Controllers\LogViewerController;
use App\Jobs\ProcessApiDataJob;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return view('welcome');
});

Route::get('/seconds', function (Request $request) {
    for ($i = 0; $i < 100; $i++) {
        $daily = false;
        $hourly = false;
        $minutes = false;
        $seconds = true;
        $key = (int) $request->key ?? 1;
        ProcessApiDataJob::dispatch(
            $key,
            $daily,
            $hourly,
            $minutes,
            $seconds,
        );
    }
});

Route::get('/minutes', function (Request $request) {
    for ($i = 0; $i < 100; $i++) {
        $daily = false;
        $hourly = false;
        $minutes = true;
        $seconds = false;
        $key = (int) $request->key ?? 1;
        ProcessApiDataJob::dispatch(
            $key,
            $daily,
            $hourly,
            $minutes,
            $seconds,
        );
    }
});

Route::get('/hourly', function (Request $request) {
    for ($i = 0; $i < 100; $i++) {
        $daily = false;
        $hourly = true;
        $minutes = false;
        $seconds = false;
        $key = (int) $request->key ?? 1;
        ProcessApiDataJob::dispatch(
            $key,
            $daily,
            $hourly,
            $minutes,
            $seconds,
        );
    }
});

Route::get('/daily', function (Request $request) {
    for ($i = 0; $i < 100; $i++) {
        $daily = true;
        $hourly = false;
        $minutes = false;
        $seconds = false;
        $key = (int) $request->key ?? 1;
        ProcessApiDataJob::dispatch(
            $key,
            $daily,
            $hourly,
            $minutes,
            $seconds,
        );
    }
});

Route::get('/logs', [LogViewerController::class, 'index'])
    ->name('logs.index');

Route::delete('/logs/clear', [LogViewerController::class, 'clear'])
    ->name('logs.clear');
