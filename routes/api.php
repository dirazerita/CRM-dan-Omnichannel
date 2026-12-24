<?php

use App\Http\Controllers\Api\ApiController;
use App\Http\Controllers\Api\McpController;
use App\Http\Controllers\Api\MobileController;
use App\Http\Controllers\PublicSite\PaymentNoticeController;
use App\Http\Controllers\PublicSite\WebhookController;
use App\Http\Controllers\PublicSite\WidgetController;
use Illuminate\Support\Facades\Route;

// Webhook kanal dan pembayaran. Keasliannya diperiksa di masing-masing penerima.
Route::match(['get', 'post'], 'webhook/{type}/{uuid}', [WebhookController::class, 'channel'])->whereUuid('uuid')->middleware('throttle:1200,1')->name('webhook.channel');
Route::post('webhook/suara/{slug}/{step}/{call?}/{leg?}', \App\Http\Controllers\PublicSite\VoiceController::class)->whereNumber('leg')->middleware('throttle:1200,1')->name('voice.hook');
Route::post('masuk/saml/{slug}', [\App\Http\Controllers\SsoController::class, 'acs'])->middleware('throttle:30,1')->name('sso.acs');
Route::get('masuk/saml/{slug}/metadata', [\App\Http\Controllers\SsoController::class, 'metadata'])->name('sso.meta');
Route::post('webhook-masuk/{token}', [WebhookController::class, 'incoming'])->middleware('throttle:120,1')->name('webhook.incoming');
Route::match(['get', 'post'], 'webhook-aplikasi/{app}/{token}', [WebhookController::class, 'app'])->middleware('throttle:600,1')->name('webhook.app');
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

// Aplikasi Android dan iOS.
Route::post('api/v1/app/masuk', [MobileController::class, 'login'])->middleware('throttle:10,1');
Route::post('api/v1/app/masuk-kode', [MobileController::class, 'pair'])->middleware('throttle:10,1');
Route::prefix('api/v1/app')->middleware(['token', 'throttle:600,1', \Illuminate\Routing\Middleware\SubstituteBindings::class])->group(function () {
    Route::controller(MobileController::class)->group(function () {
        Route::post('keluar', 'logout');
        Route::post('ruang/{workspace}', 'switch')->whereNumber('workspace');
        Route::get('beranda', 'home');
        Route::get('kabar', 'news');
        Route::get('push', 'pushConfig');
        Route::post('push', 'pushRegister');
        Route::get('tugas', 'tasks');
        Route::post('tugas', 'storeTask');
        Route::get('kontak', 'contacts')->middleware('izin:contacts.view');
        Route::get('kontak/{id}', 'contact')->whereNumber('id')->middleware('izin:contacts.view');
        Route::post('kontak', 'storeContact')->middleware('izin:contacts.edit');
        Route::get('deal', 'deals')->middleware('izin:deals.view');
        Route::post('deal/{id}', 'moveDeal')->whereNumber('id')->middleware('izin:deals.edit');
        Route::get('telepon', 'calls')->middleware('izin:calls.use');
        Route::get('kunjungan', 'visits')->middleware('izin:deals.view');
    });
    Route::post('kabar/baca', [\App\Http\Controllers\AppController::class, 'readAll']);
    Route::post('status', [\App\Http\Controllers\AppController::class, 'status']);
    Route::post('tugas/{task}/selesai', [\App\Http\Controllers\TaskController::class, 'finish'])->whereNumber('task');
    Route::middleware('izin:inbox.view')->controller(\App\Http\Controllers\InboxController::class)->group(function () {
        Route::get('inbox', 'list');
        Route::get('inbox/{conversation}', 'show')->whereNumber('conversation');
        Route::post('inbox/{conversation}/pesan', 'send')->whereNumber('conversation');
        Route::post('inbox/{conversation}/aksi', 'act')->whereNumber('conversation');
        Route::post('inbox/{conversation}/bantu', 'assist')->whereNumber('conversation');
        Route::post('unggah', 'upload');
    });
    Route::middleware('izin:calls.use')->controller(\App\Http\Controllers\PhoneController::class)->group(function () {
        Route::post('telepon/mode', 'mode');
        Route::post('telepon/panggil', 'dial');
        Route::post('telepon/layar', 'appLink');
        Route::post('telepon/tolak/{leg}', 'decline')->whereNumber('leg');
    });
    Route::middleware('izin:deals.view')->controller(\App\Http\Controllers\VisitController::class)->group(function () {
        Route::post('kunjungan/masuk', 'checkIn');
        Route::get('kunjungan/rute', 'route');
        Route::post('kunjungan/{visit}/keluar', 'checkOut')->whereNumber('visit');
    });
});
Route::post('mcp', McpController::class)->middleware(['token', 'throttle:120,1'])->name('mcp');
