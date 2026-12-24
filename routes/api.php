<?php

use App\Http\Controllers\Api\ApiController;
use App\Http\Controllers\Api\McpController;
use App\Http\Controllers\PublicSite\PaymentNoticeController;
use App\Http\Controllers\PublicSite\WebhookController;
use App\Http\Controllers\PublicSite\WidgetController;
use Illuminate\Support\Facades\Route;

// Webhook kanal dan pembayaran. Keasliannya diperiksa di masing-masing penerima.
Route::match(['get', 'post'], 'webhook/{type}/{uuid}', [WebhookController::class, 'channel'])->whereUuid('uuid')->middleware('throttle:1200,1')->name('webhook.channel');
Route::post('webhook/suara/{slug}/{step}/{call?}/{leg?}', \App\Http\Controllers\PublicSite\VoiceController::class)->whereNumber('leg')->middleware('throttle:1200,1')->name('voice.hook');
Route::post('webhook-masuk/{token}', [WebhookController::class, 'incoming'])->middleware('throttle:120,1')->name('webhook.incoming');
Route::post('bayar/notifikasi/midtrans', [PaymentNoticeController::class, 'midtrans'])->name('pay.midtrans');
Route::post('bayar/notifikasi/xendit', [PaymentNoticeController::class, 'xendit'])->name('pay.xendit');

// Widget live chat (dipanggil dari website pelanggan).
Route::prefix('w/{uuid}')->whereUuid('uuid')->middleware('throttle:240,1')->group(function () {
    Route::post('mulai', [WidgetController::class, 'start']);
    Route::post('kirim', [WidgetController::class, 'send']);
    Route::post('berkas', [WidgetController::class, 'upload'])->middleware('throttle:20,1');
    Route::post('sinkron', [WidgetController::class, 'sync']);
    Route::post('nilai', [WidgetController::class, 'rate']);
});

Route::prefix('api/v1')->middleware(['token', 'throttle:300,1', \Illuminate\Routing\Middleware\SubstituteBindings::class])->group(function () {
    Route::get('me', [ApiController::class, 'me']);
    Route::get('contacts', [ApiController::class, 'contacts']);
    Route::post('contacts', [ApiController::class, 'storeContact']);
    Route::get('contacts/{contact}', [ApiController::class, 'contact']);
    Route::patch('contacts/{contact}', [ApiController::class, 'updateContact']);
    Route::get('channels', [ApiController::class, 'channels']);
    Route::get('conversations', [ApiController::class, 'conversations']);
    Route::get('conversations/{conversation}/messages', [ApiController::class, 'messages']);
    Route::post('conversations/{conversation}/messages', [ApiController::class, 'reply']);
    Route::post('conversations/{conversation}/resolve', [ApiController::class, 'resolve']);
    Route::post('messages', [ApiController::class, 'send']);
    Route::get('deals', [ApiController::class, 'deals']);
    Route::post('deals', [ApiController::class, 'storeDeal']);
    Route::patch('deals/{deal}', [ApiController::class, 'updateDeal']);
    Route::get('tickets', [ApiController::class, 'tickets']);
    Route::post('tickets', [ApiController::class, 'storeTicket']);
    Route::get('products', [ApiController::class, 'products']);
    Route::post('products', [ApiController::class, 'storeProduct']);
    Route::get('orders', [ApiController::class, 'orders']);
    Route::post('orders', [ApiController::class, 'storeOrder']);
});
Route::post('mcp', McpController::class)->middleware(['token', 'throttle:120,1'])->name('mcp');
