<?php

use App\Http\Controllers\OrderImportController;
use App\Http\Controllers\OrderPageController;
use Illuminate\Support\Facades\Route;

Route::get('/', [OrderPageController::class, 'index'])->name('orders.index');
Route::get('/orders/data', [OrderPageController::class, 'data'])->name('orders.data');
Route::post('/orders/import',[OrderImportController::class, 'import'])->name('orders.import');
Route::get('/orders/imports/latest', [OrderImportController::class, 'latest'])->name('orders.import.latest');
Route::get('/orders/imports/{orderImport}/duplicates', [OrderImportController::class, 'duplicates'])->name('orders.import.duplicates');
Route::get('/orders/imports/{orderImport}/duplicates/data', [OrderImportController::class, 'duplicatesData'])->name('orders.import.duplicates.data');
Route::get('/orders/imports/{orderImport}', [OrderImportController::class, 'show'])->name('orders.import.status');
