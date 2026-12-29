<?php

use App\Http\Controllers\CatalogController;
use App\Http\Controllers\CorrectionController;
use App\Http\Controllers\DiscoveryController;
use App\Http\Controllers\LegalController;
use App\Http\Middleware\CorrectionIntake;
use Illuminate\Support\Facades\Route;

Route::middleware('throttle:60,1')->group(function () {
    Route::get('/', [DiscoveryController::class, 'home'])->name('home');
    Route::get('/privacy', [LegalController::class, 'show'])->name('legal.privacy');
    Route::get('/terms', [LegalController::class, 'show'])->name('legal.terms');
    Route::get('/rights', [LegalController::class, 'show'])->name('legal.rights');
    Route::get('/search', [DiscoveryController::class, 'search'])->name('discovery.search');
    Route::get('/{type}', [DiscoveryController::class, 'index'])->whereIn('type', ['artists', 'releases', 'recordings'])->name('discovery.index');
    Route::get('/{type}/{id}/listening', [DiscoveryController::class, 'listening'])->whereIn('type', ['recordings', 'releases'])->whereNumber('id')->name('discovery.listening');
    Route::get('/{type}/{id}', [DiscoveryController::class, 'show'])->whereIn('type', ['artists', 'releases', 'recordings'])->whereNumber('id')->name('discovery.show');
});

Route::middleware(CorrectionIntake::class)->group(function () {
    Route::get('/{type}/{id}/corrections/new', [CorrectionController::class, 'form'])->whereIn('type', ['artists', 'releases', 'recordings'])->whereNumber('id')->middleware('throttle:correction-form')->name('corrections.form');
    Route::post('/{type}/{id}/corrections', [CorrectionController::class, 'submit'])->whereIn('type', ['artists', 'releases', 'recordings'])->whereNumber('id')->middleware('throttle:correction-submit')->name('corrections.submit');
});

Route::middleware(['auth', 'verified'])->group(function () {
    Route::prefix('admin/corrections')->middleware('can:catalog.review')->group(function () {
        Route::get('/', [CorrectionController::class, 'index'])->name('corrections.index');
        Route::get('/{id}', [CorrectionController::class, 'show'])->whereNumber('id')->name('corrections.show');
        Route::post('/{id}/decision', [CorrectionController::class, 'decide'])->whereNumber('id')->name('corrections.decide');
    });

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
