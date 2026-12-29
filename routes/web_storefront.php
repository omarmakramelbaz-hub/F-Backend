<?php
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Site\StorefrontController;

// Included from web.php: session cookies and CSRF apply to every command.
Route::prefix('shop')->name('storefront.')->group(function () {
    Route::post('branches',[StorefrontController::class,'branches'])->middleware('throttle:20,1,shop-branches')->name('branches');
    Route::get('site.js',[StorefrontController::class,'script'])->name('client-script');
    Route::get('catalog',[StorefrontController::class,'catalog'])->middleware('throttle:90,1,shop-catalog')->name('catalog');
    Route::post('addresses',[StorefrontController::class,'suggestions'])->middleware('throttle:20,1,shop-addresses')->name('addresses');
    Route::post('quote',[StorefrontController::class,'quote'])->middleware('throttle:15,1,shop-quote')->name('quote');
    Route::post('checkout',[StorefrontController::class,'checkout'])->middleware('throttle:6,1,shop-checkout')->name('checkout');
});
