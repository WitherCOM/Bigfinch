<?php

use App\Filament\Pages\ConfirmPassword;
use App\Http\Controllers\GocardlessController;
use App\Http\Controllers\QuickTransactionController;
use Illuminate\Support\Facades\Route;

Route::get('/gocardless/callback', [GocardlessController::class, 'callback'])->name('gocardless.callback');

Route::get('/password/confirm', fn () => redirect(ConfirmPassword::getUrl()))->name('password.confirm');

Route::get('/manifest.webmanifest', function () {
    return response()->json([
        'name' => config('app.name').' – '.__('New transaction'),
        'short_name' => __('New transaction'),
        'start_url' => route('quick-add', absolute: false),
        'scope' => '/',
        'display' => 'standalone',
        'background_color' => '#ffffff',
        'theme_color' => '#f59e0b',
        'icons' => [
            ['src' => asset('icons/icon-192.png'), 'sizes' => '192x192', 'type' => 'image/png', 'purpose' => 'any maskable'],
            ['src' => asset('icons/icon-512.png'), 'sizes' => '512x512', 'type' => 'image/png', 'purpose' => 'any maskable'],
        ],
    ], headers: ['Content-Type' => 'application/manifest+json']);
})->name('pwa.manifest');

Route::middleware('auth')->prefix('quick-add')->group(function () {
    Route::get('/', [QuickTransactionController::class, 'show'])->name('quick-add');
    Route::get('/token', [QuickTransactionController::class, 'token'])->name('quick-add.token');
    Route::post('/', [QuickTransactionController::class, 'store'])->name('quick-add.store');
});
