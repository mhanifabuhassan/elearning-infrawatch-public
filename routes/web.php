<?php

use App\Http\Controllers\MonitoringController;
use App\Http\Controllers\ServerController;
use App\Http\Controllers\SessionController;
use Illuminate\Support\Facades\Route;

Route::view('/login', 'login')->middleware('guest')->name('login');
Route::post('/login', [SessionController::class, 'store'])->middleware(['guest', 'throttle:5,1']);
Route::post('/logout', [SessionController::class, 'destroy'])->middleware('auth')->name('logout');
Route::middleware(['auth', 'can:admin'])->group(function () {
    Route::get('/api/status', fn () => response()->json(['mode' => config('monitoring.mode')])
        ->header('Cache-Control', 'private, no-store'))->name('api.status');
    Route::get('/', [MonitoringController::class, 'overview'])->name('dashboard');
    Route::get('/websites', [MonitoringController::class, 'websites']);
    Route::get('/alerts', [MonitoringController::class, 'alerts']);
    Route::resource('servers', ServerController::class)->except('show');
    Route::get('/servers/{server}', [MonitoringController::class, 'show'])->name('servers.show');
});
