<?php

use App\Http\Controllers\Web\PublicMenuWebController;
use App\Http\Controllers\Web\PublicQrWebController;
use Illuminate\Support\Facades\Route;

Route::get('/m/{restaurantSlug}/{menuSlug?}', [PublicMenuWebController::class, 'show'])
    ->name('public.menu.web');

Route::get('/q/{token}', [PublicQrWebController::class, 'resolveQr'])
    ->name('public.qr.web');

Route::get('/track/{trackingToken}', [PublicQrWebController::class, 'trackOrder'])
    ->name('public.track.web');

Route::get('/{any?}', function () {
    return view('app');
})->where('any', '^(?!api/|up$|storage/).*$')->name('spa.entry');
