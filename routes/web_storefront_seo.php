<?php
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Site\StorefrontSeoController;

// Editorial pages contain no branch inventory, prices, or customer location data.
Route::get('/products', [StorefrontSeoController::class, 'index'])->name('storefront.products');
Route::get('/products/{slug}', [StorefrontSeoController::class, 'category'])
    ->where('slug', 'feseekh|renga|sardines|bottarga')->name('storefront.product-category');
Route::get('/sitemap.xml', [StorefrontSeoController::class, 'sitemap'])->name('storefront.sitemap');
// Another restaurant's own: Fasakhansta's site has files of these names, which the web server sends itself.
Route::get('/robots.txt', [\App\Http\Controllers\Site\StorefrontController::class, 'robots']);
Route::get('/privacy-policy.html', [\App\Http\Controllers\Site\StorefrontController::class, 'privacy'])->name('client-privacy');
