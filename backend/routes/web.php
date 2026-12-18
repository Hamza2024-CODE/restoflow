<?php

use App\Http\Controllers\Web\PublicMenuWebController;
use Illuminate\Support\Facades\Route;

Route::get('/m/{restaurantSlug}/{menuSlug?}', [PublicMenuWebController::class, 'show'])
    ->name('public.menu.web');

Route::get('/{any?}', function () {
    return view('app');
})->where('any', '^(?!api/|up$|storage/).*$')->name('spa.entry');
