<?php

use App\Http\Controllers\CatalogController;
use App\Http\Controllers\DiscoveryController;
use Illuminate\Support\Facades\Route;

Route::middleware('throttle:60,1')->group(function () {
    Route::get('/', [DiscoveryController::class, 'home'])->name('home');
    Route::get('/search', [DiscoveryController::class, 'search'])->name('discovery.search');
    Route::get('/{type}', [DiscoveryController::class, 'index'])->whereIn('type', ['artists', 'releases', 'recordings'])->name('discovery.index');
    Route::get('/{type}/{id}/listening', [DiscoveryController::class, 'listening'])->whereIn('type', ['recordings', 'releases'])->whereNumber('id')->name('discovery.listening');
    Route::get('/{type}/{id}', [DiscoveryController::class, 'show'])->whereIn('type', ['artists', 'releases', 'recordings'])->whereNumber('id')->name('discovery.show');
});

Route::middleware(['auth', 'verified'])->group(function () {
    Route::inertia('dashboard', 'dashboard')->name('dashboard');

    Route::prefix('admin/catalog')->middleware('can:catalog.view')->group(function () {
        Route::get('/lookup/{type}', [CatalogController::class, 'lookup'])->whereIn('type', ['artists', 'recordings'])->name('catalog.lookup');
        Route::get('/{type?}', [CatalogController::class, 'index'])->whereIn('type', ['artists', 'releases', 'recordings'])->name('catalog.index');
        Route::get('/{type}/{id}', [CatalogController::class, 'show'])->whereIn('type', ['artists', 'releases', 'recordings'])->whereNumber('id')->name('catalog.show');
        Route::post('/{type}', [CatalogController::class, 'store'])->whereIn('type', ['artists', 'releases', 'recordings'])->name('catalog.store');
        Route::patch('/{type}/{id}', [CatalogController::class, 'update'])->whereIn('type', ['artists', 'releases', 'recordings'])->whereNumber('id')->name('catalog.update');
        Route::post('/{type}/{id}/relationships/{command}', [CatalogController::class, 'relationship'])->whereIn('type', ['artists', 'releases', 'recordings'])->whereNumber('id')->whereIn('command', ['alias', 'billing', 'track', 'billing-order', 'track-order'])->name('catalog.relationship');
        Route::post('/{type}/{id}/provenance/{command}', [CatalogController::class, 'provenance'])->whereIn('type', ['artists', 'releases', 'recordings'])->whereNumber('id')->whereIn('command', ['metadata-claim', 'credit', 'relationship-claim', 'evidence'])->name('catalog.provenance');
        Route::post('/{type}/{id}/verification', [CatalogController::class, 'verify'])->whereIn('type', ['artists', 'releases', 'recordings'])->whereNumber('id')->name('catalog.verify');
        Route::post('/{type}/{id}/revisions', [CatalogController::class, 'draft'])->whereIn('type', ['artists', 'releases', 'recordings'])->whereNumber('id')->name('catalog.draft');
        Route::post('/{type}/{id}/revisions/{revision}/transition', [CatalogController::class, 'transition'])->whereIn('type', ['artists', 'releases', 'recordings'])->whereNumber(['id', 'revision'])->name('catalog.transition');
    });
});

require __DIR__.'/settings.php';
