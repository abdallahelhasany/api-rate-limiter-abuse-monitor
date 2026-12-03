<?php

use App\Http\Controllers\Api\DocumentController;
use App\Http\Controllers\Api\ExportController;
use App\Http\Controllers\Api\MeController;
use App\Http\Controllers\Api\PingController;
use App\Http\Controllers\Api\SearchController;
use App\Http\Middleware\ResolveApiIdentity;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->middleware(ResolveApiIdentity::class)->group(function () {
    Route::get('ping', PingController::class)->middleware('rate.group:default');
    Route::get('me', MeController::class)->middleware('rate.group:default');

    Route::get('documents', [DocumentController::class, 'index'])->middleware('rate.group:default');
    Route::post('documents', [DocumentController::class, 'store'])->middleware('rate.group:write');

    Route::get('search', SearchController::class)->middleware('rate.group:search');
    Route::get('reports/export', ExportController::class)->middleware('rate.group:export');
});
