<?php

use App\Http\Controllers\Site\ChatMenuController;
use Illuminate\Support\Facades\Route;

// Loaded from web.php: session cookies and CSRF apply.
// «إرسال المنيو»: the customer's personal menu link from a WhatsApp/Messenger/Instagram chat.
Route::get('/m/{token}', [ChatMenuController::class, 'show'])->middleware('throttle:show,1,chat-menu-NAME')->name('chat-menu.NAME');
Route::get('/m/{token}/menu', [ChatMenuController::class, 'menu'])->middleware('throttle:menu,1,chat-menu-NAME')->name('chat-menu.NAME');
Route::post('/m/{token}/quote', [ChatMenuController::class, 'quote'])->middleware('throttle:quote,1,chat-menu-NAME')->name('chat-menu.NAME');
Route::post('/m/{token}', [ChatMenuController::class, 'submit'])->middleware('throttle:submit,1,chat-menu-NAME')->name('chat-menu.NAME');

Route::group(['prefix' => 'admin/chat-menu', 'middleware' => ['lang', 'IsAdmin']], function () {
    Route::post('/link', [ChatMenuController::class, 'link'])->middleware('throttle:30,1')->name('chat-menu.link');
    Route::post('/links', [ChatMenuController::class, 'links'])->middleware('throttle:30,1')->name('chat-menu.links');
});
