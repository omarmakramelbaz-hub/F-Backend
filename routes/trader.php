<?php

use App\Http\Controllers\Dashboard\TraderAccountsController;
use App\Http\Controllers\TraderController;
use Illuminate\Support\Facades\Route;

// The pages of a trader's books: his own, and the same ones for the main owner to look at.
$pages = function () {
    Route::get('/', [TraderController::class, 'home'])->name('home');
    Route::get('/people/{kind}', [TraderController::class, 'people'])->where('kind', 'customers|suppliers')->name('people');
    Route::get('/person/{id}', [TraderController::class, 'person'])->whereNumber('id')->name('person');
    Route::get('/expenses', [TraderController::class, 'expenses'])->name('expenses');
    Route::get('/profit', [TraderController::class, 'profit'])->name('profit');
    Route::get('/partners', [TraderController::class, 'partners'])->name('partners');
    Route::get('/partners/{id}', [TraderController::class, 'partner'])->whereNumber('id')->name('partner');
};

Route::prefix('trader')->name('trader.')->middleware(\App\Http\Middleware\TraderGate::class)->group(function () use ($pages) {
    $pages();
    Route::get('/account', [TraderController::class, 'account'])->name('account');
    Route::middleware('throttle:120,1')->group(function () {
        Route::post('/people/{kind}', [TraderController::class, 'savePerson'])->where('kind', 'customers|suppliers')->name('person.add');
        Route::post('/person/{id}', [TraderController::class, 'savePerson'])->whereNumber('id')->name('person.save');
        Route::post('/goods/{kind}', [TraderController::class, 'goods'])->where('kind', 'customers|suppliers')->name('goods');
        Route::post('/money/{kind}', [TraderController::class, 'money'])->where('kind', 'customers|suppliers')->name('money');
        Route::post('/expenses', [TraderController::class, 'saveExpense'])->name('expense.add');
        Route::post('/partners', [TraderController::class, 'savePartner'])->name('partner.add');
        Route::post('/partners/{id}', [TraderController::class, 'savePartner'])->whereNumber('id')->name('partner.save');
        Route::post('/withdraw', [TraderController::class, 'withdraw'])->name('withdraw');
        Route::post('/cancel/{id}', [TraderController::class, 'cancel'])->whereNumber('id')->name('cancel');
        Route::post('/password', [TraderController::class, 'password'])->middleware('throttle:10,1')->name('password');
        Route::post('/logout', [TraderController::class, 'logout'])->name('logout');
    });
});

Route::prefix('admin/traders')->name('traders.')->middleware('IsAdmin')->group(function () use ($pages) {
    Route::get('/', [TraderAccountsController::class, 'index'])->name('index');
    Route::post('/', [TraderAccountsController::class, 'store'])->middleware('throttle:20,1')->name('store');
    Route::post('/{trader}/update', [TraderAccountsController::class, 'update'])->whereNumber('trader')->name('update');
    Route::post('/{trader}/active', [TraderAccountsController::class, 'active'])->whereNumber('trader')->name('active');
    Route::post('/{trader}/password', [TraderAccountsController::class, 'password'])->whereNumber('trader')->name('password');
    Route::prefix('{trader}/books')->where(['trader' => '[0-9]+'])->name('books.')->group($pages);
});
