<?php

use App\Http\Controllers\ApiKeyController;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DocsController;
use App\Http\Controllers\PlanController;
use Illuminate\Support\Facades\Route;

Route::get('/', fn () => redirect()->route('dashboard'));

Route::get('/docs', [DocsController::class, 'index'])->name('docs');

Route::middleware('guest')->group(function () {
    Route::get('/login', [LoginController::class, 'create'])->name('login');
    Route::post('/login', [LoginController::class, 'store']);
    Route::get('/demo/{email}', [LoginController::class, 'demo'])->name('demo.login');
});

Route::post('/logout', [LoginController::class, 'destroy'])->middleware('auth')->name('logout');

Route::middleware('auth')->group(function () {
    Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard');
    Route::get('/dashboard/identities/{type}/{id}', [DashboardController::class, 'showIdentity'])->name('identities.show');

    Route::get('/keys', [ApiKeyController::class, 'index'])->name('keys.index');
    Route::post('/keys', [ApiKeyController::class, 'store'])->name('keys.store');
    Route::patch('/keys/{apiKey}/revoke', [ApiKeyController::class, 'revoke'])->name('keys.revoke');

    Route::get('/plans', [PlanController::class, 'index'])->name('plans.index');
    Route::get('/plans/{plan}/edit', [PlanController::class, 'edit'])->name('plans.edit');
    Route::put('/plans/{plan}', [PlanController::class, 'update'])->name('plans.update');
});
