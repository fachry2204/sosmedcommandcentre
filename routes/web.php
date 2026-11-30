<?php

use Illuminate\Support\Facades\Route;

$frontendIndex = public_path('frontend/index.html');

Route::view('/privacy-policy', 'legal.privacy-policy')->name('legal.privacy-policy');
Route::view('/terms', 'legal.terms')->name('legal.terms');
Route::view('/data-deletion', 'legal.data-deletion')->name('legal.data-deletion');

Route::get('/{path?}', function () use ($frontendIndex) {
    abort_unless(is_file($frontendIndex), 404, 'Frontend belum tersedia. Jalankan npm run build terlebih dahulu.');

    // Always revalidate the SPA shell so a new deploy is picked up immediately;
    // hashed assets under /frontend/assets can still be cached long-term.
    return response()->file($frontendIndex, [
        'Cache-Control' => 'no-cache, no-store, must-revalidate',
        'Pragma' => 'no-cache',
        'Expires' => '0',
    ]);
})->where('path', '^(?!api(?:/|$)|up$).*$');
