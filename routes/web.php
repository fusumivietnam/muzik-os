<?php

use App\Http\Controllers\CatalogController;
use Illuminate\Support\Facades\Route;

Route::inertia('/', 'welcome')->name('home');

Route::middleware(['auth', 'verified'])->group(function () {
    Route::inertia('dashboard', 'dashboard')->name('dashboard');

    Route::prefix('admin/catalog')->middleware('can:catalog.view')->group(function () {
        Route::get('/{type?}', [CatalogController::class, 'index'])->whereIn('type', ['artists', 'releases', 'recordings'])->name('catalog.index');
        Route::get('/{type}/{id}', [CatalogController::class, 'show'])->whereIn('type', ['artists', 'releases', 'recordings'])->whereNumber('id')->name('catalog.show');
        Route::post('/{type}', [CatalogController::class, 'store'])->whereIn('type', ['artists', 'releases', 'recordings'])->name('catalog.store');
        Route::patch('/{type}/{id}', [CatalogController::class, 'update'])->whereIn('type', ['artists', 'releases', 'recordings'])->whereNumber('id')->name('catalog.update');
    });
});

require __DIR__.'/settings.php';
