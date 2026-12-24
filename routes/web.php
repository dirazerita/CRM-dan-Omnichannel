<?php

use App\Http\Controllers as C;
use App\Http\Controllers\PublicSite as P;
use Illuminate\Support\Facades\Route;

Route::get('/', fn () => auth()->check() ? redirect()->route('dashboard') : redirect()->route('login'));
Route::get('manifest.webmanifest', [C\AppController::class, 'manifest'])->name('manifest');

Route::middleware('guest')->group(function () {
    Route::get('masuk', [C\AuthController::class, 'login'])->name('login');
    Route::post('masuk', [C\AuthController::class, 'attempt'])->middleware('throttle:10,1');
    Route::get('daftar', [C\AuthController::class, 'register'])->name('register');
    Route::post('daftar', [C\AuthController::class, 'store'])->middleware('throttle:6,1');
    Route::get('masuk/sso', [C\SsoController::class, 'form'])->name('sso');
    Route::get('masuk/sso/balik', [C\SsoController::class, 'callback'])->middleware('throttle:20,1')->name('sso.callback');
    Route::get('masuk/sso/selesai', [C\SsoController::class, 'finish'])->middleware('throttle:20,1')->name('sso.finish');
    Route::get('masuk/sso/{slug}', [C\SsoController::class, 'start'])->middleware('throttle:20,1')->name('sso.start');
    Route::get('kode', [C\AuthController::class, 'challenge'])->name('2fa');
    Route::post('kode', [C\AuthController::class, 'verify'])->middleware('throttle:6,1');
    Route::get('lupa', [C\AuthController::class, 'forgot'])->name('password.request');
    Route::post('lupa', [C\AuthController::class, 'sendLink'])->middleware('throttle:4,1')->name('password.email');
    Route::get('atur-ulang/{token}', [C\AuthController::class, 'reset'])->name('password.reset');
    Route::post('atur-ulang', [C\AuthController::class, 'update'])->middleware('throttle:6,1')->name('password.update');
});
Route::post('keluar', [C\AuthController::class, 'logout'])->middleware('auth')->name('logout');

// ------------------------------------------------------------------ halaman publik
Route::get('w/{uuid}', [P\WidgetController::class, 'frame'])->whereUuid('uuid')->name('widget.frame');
Route::get('aplikasi/telepon/{code}', [C\PhoneController::class, 'enter'])->middleware('throttle:30,1')->name('phone.enter');
Route::get('w/{uuid}/coba', [P\WidgetController::class, 'demo'])->whereUuid('uuid')->name('widget.demo');
Route::get('f/{slug}', [P\FormController::class, 'show'])->name('public.form');
Route::post('f/{slug}', [P\FormController::class, 'submit'])->middleware('throttle:12,1');
Route::get('toko/{slug}', [P\StoreController::class, 'index'])->name('public.store');
Route::post('toko/{slug}', [P\StoreController::class, 'checkout'])->middleware('throttle:12,1');
Route::get('toko/{slug}/tujuan', [P\StoreController::class, 'destinations'])->middleware('throttle:60,1')->name('public.store.dest');
Route::post('toko/{slug}/ongkir', [P\StoreController::class, 'rates'])->middleware('throttle:60,1')->name('public.store.rates');
Route::get('invoice/{token}', [P\StoreController::class, 'invoice'])->name('public.invoice');
Route::post('invoice/{token}/bayar', [P\StoreController::class, 'pay'])->middleware('throttle:20,1')->name('public.pay');
Route::post('invoice/{token}/debit-berhenti', [P\StoreController::class, 'stopAuto'])->middleware('throttle:10,1')->name('public.autostop');
Route::post('invoice/{token}/bukti', [P\StoreController::class, 'proof'])->middleware('throttle:6,1')->name('public.proof');
Route::get('bayar/demo/{reference}', [P\StoreController::class, 'demoPay'])->name('public.pay.demo');
Route::post('bayar/demo/{reference}', [P\StoreController::class, 'demoPaid']);
Route::get('penawaran/{token}', [P\QuoteController::class, 'show'])->name('public.quote');
Route::post('penawaran/{token}', [P\QuoteController::class, 'answer'])->middleware('throttle:10,1');
Route::get('h/{slug}/{page}', [P\PageController::class, 'show'])->name('public.page');
Route::prefix('situs/{slug}')->controller(P\SiteController::class)->group(function () {
    Route::get('/', 'home')->name('public.site');
    Route::get('sitemap.xml', 'sitemap')->name('public.site.map');
    Route::get('blog', 'blog')->name('public.blog');
    Route::get('blog/rss.xml', 'feed')->name('public.blog.feed');
    Route::get('blog/{post}', 'post')->name('public.blog.post');
    Route::get('{page}', 'page')->name('public.site.page');
});
Route::get('booking/{slug}', [P\BookingController::class, 'index'])->name('public.booking');
Route::get('booking/{slug}/jam', [P\BookingController::class, 'slots'])->middleware('throttle:120,1')->name('public.booking.slots');
Route::post('booking/{slug}', [P\BookingController::class, 'store'])->middleware('throttle:10,1');
Route::get('jadwal/{token}', [P\BookingController::class, 'show'])->name('public.booking.show');
Route::post('jadwal/{token}', [P\BookingController::class, 'act'])->middleware('throttle:10,1');
Route::get('bantuan/{slug}', [P\HelpController::class, 'index'])->name('public.help');
Route::get('bantuan/{slug}/a/{article}', [P\HelpController::class, 'article'])->name('public.article');
Route::post('bantuan/{slug}/a/{article}', [P\HelpController::class, 'feedback'])->middleware('throttle:20,1');
Route::get('bantuan/{slug}/tiket', [P\HelpController::class, 'ticketForm'])->name('public.ticket.new');
Route::post('bantuan/{slug}/tiket', [P\HelpController::class, 'ticketStore'])->middleware('throttle:6,1');
Route::get('tiket/{token}', [P\HelpController::class, 'ticket'])->name('public.ticket');
Route::post('tiket/{token}', [P\HelpController::class, 'ticketReply'])->middleware('throttle:10,1');
Route::get('komunitas/{slug}', [P\ForumController::class, 'index'])->name('public.forum');
Route::post('komunitas/{slug}', [P\ForumController::class, 'store'])->middleware('throttle:6,1');
Route::get('komunitas/{slug}/{topic}', [P\ForumController::class, 'show'])->whereNumber('topic')->name('public.forum.topic');
Route::post('komunitas/{slug}/{topic}', [P\ForumController::class, 'reply'])->whereNumber('topic')->middleware('throttle:10,1');
Route::post('komunitas/{slug}/{topic}/suka', [P\ForumController::class, 'like'])->whereNumber('topic')->middleware('throttle:30,1')->name('public.forum.like');
Route::get('kelas/{slug}', [P\CourseController::class, 'index'])->name('public.courses');
Route::get('kelas/{slug}/{course}', [P\CourseController::class, 'show'])->name('public.course');
Route::post('kelas/{slug}/{course}', [P\CourseController::class, 'enroll'])->middleware('throttle:8,1');
Route::get('belajar/{token}', [P\CourseController::class, 'learn'])->name('public.learn');
Route::post('belajar/{token}', [P\CourseController::class, 'mark'])->middleware('throttle:60,1');
Route::get('belajar/{token}/sertifikat', [P\CourseController::class, 'certificate'])->name('public.certificate');
Route::get('nilai/{token}', [P\SurveyController::class, 'show'])->name('public.survey');
Route::post('nilai/{token}', [P\SurveyController::class, 'store'])->middleware('throttle:10,1');
Route::get('kalender/{workspace}/{user}/{v}.ics', [P\CalendarController::class, 'show'])->middleware(['signed', 'throttle:60,1'])->whereNumber(['workspace', 'user'])->name('public.calendar');
Route::get('k/{code}', [P\LinkController::class, 'click']);
Route::get('o/{code}', [P\LinkController::class, 'open']);
Route::get('l/{code}', [P\LinkController::class, 'chat'])->name('public.link');
Route::get('berhenti/{code}', [P\LinkController::class, 'unsubscribe']);
Route::post('berhenti/{code}', [P\LinkController::class, 'unsubscribed'])->middleware('throttle:10,1');

// ------------------------------------------------------------------ aplikasi
Route::prefix('app')->middleware(['auth', 'ws'])->group(function () {
    Route::get('/', [C\DashboardController::class, 'index'])->name('dashboard');
    Route::get('cari', [C\AppController::class, 'search'])->name('search');
    Route::get('notifikasi', [C\AppController::class, 'notifications'])->name('notifications');
    Route::post('notifikasi/baca', [C\AppController::class, 'readAll'])->name('notifications.read');
    Route::post('push', [C\AppController::class, 'subscribe'])->name('push');
    Route::post('status', [C\AppController::class, 'status'])->name('status');
    Route::get('profil', [C\ProfileController::class, 'show'])->name('profile');
    Route::post('profil', [C\ProfileController::class, 'update'])->name('profile.update');
    Route::post('sambung-hp', [C\ProfileController::class, 'pair'])->middleware('throttle:10,1')->name('pair');
    Route::post('profil/sandi', [C\ProfileController::class, 'password'])->name('profile.password');
    Route::post('profil/2fa', [C\ProfileController::class, 'twoFactor'])->name('profile.2fa');
    Route::post('ruang/{id}/pindah', [C\AppController::class, 'switch'])->name('workspace.switch');
    Route::post('ruang', [C\AppController::class, 'storeWorkspace'])->name('workspace.store');

    Route::prefix('inbox')->middleware('izin:inbox.view')->controller(C\InboxController::class)->group(function () {
        Route::get('/', 'index')->name('inbox');
        Route::get('daftar', 'list')->name('inbox.list');
        Route::get('blibli', [C\BlibliChatController::class, 'show'])->name('inbox.blibli');
        Route::post('blibli', [C\BlibliChatController::class, 'token']);
        Route::post('massal', 'bulk')->name('inbox.bulk');
        Route::post('baru', 'compose')->name('inbox.compose');
        Route::post('tampilan', 'saveView')->name('inbox.views');
        Route::delete('tampilan/{view}', 'deleteView')->name('inbox.views.delete');
        Route::post('unggah', 'upload')->name('inbox.upload');
        Route::post('poles', 'rewrite')->name('inbox.rewrite');
        Route::get('{conversation}', 'show')->whereNumber('conversation')->name('inbox.show');
        Route::post('{conversation}/pesan', 'send')->name('inbox.send');
        Route::post('{conversation}/aksi', 'act')->name('inbox.act');
        Route::post('{conversation}/makro/{macro}', 'macro')->name('inbox.macro');
        Route::post('{conversation}/bantu', 'assist')->name('inbox.assist');
        Route::post('{conversation}/reaksi', 'react')->name('inbox.react');
        Route::post('{conversation}/buat', 'make')->name('inbox.make');
        Route::post('pesan/{message}/ulang', 'retry')->name('inbox.retry');
        Route::delete('pesan/{message}', 'cancel')->name('inbox.cancel');
        Route::delete('{conversation}', 'destroy')->middleware('izin:inbox.delete')->name('inbox.destroy');
    });

    Route::prefix('simulator')->middleware('izin:inbox.view')->controller(C\SimulatorController::class)->group(function () {
        Route::get('/', 'index')->name('inbox.simulator');
        Route::post('/', 'send')->name('inbox.simulator.send');
        Route::get('pesan', 'messages')->name('inbox.simulator.messages');
    });

    Route::prefix('kontak')->middleware('izin:contacts.view')->controller(C\ContactController::class)->group(function () {
        Route::get('/', 'index')->name('contacts.index');
        Route::post('/', 'store')->middleware('izin:contacts.edit')->name('contacts.store');
        Route::get('ekspor', 'export')->middleware('izin:contacts.export')->name('contacts.export');
        Route::post('kartu-nama', 'card')->middleware(['izin:contacts.edit', 'throttle:20,1'])->name('contacts.card');
        Route::get('impor', 'importForm')->middleware('izin:contacts.export')->name('contacts.import');
        Route::post('impor', 'import')->middleware('izin:contacts.export');
        Route::post('massal', 'bulk')->middleware('izin:contacts.edit')->name('contacts.bulk');
        Route::get('ganda', 'duplicates')->middleware('izin:contacts.delete')->name('contacts.duplicates');
        Route::post('gabung', 'merge')->middleware('izin:contacts.delete')->name('contacts.merge');
        Route::get('segmen', 'segments')->name('contacts.segments');
        Route::post('segmen', 'saveSegment')->middleware('izin:contacts.edit')->name('contacts.segments.save');
        Route::delete('segmen/{segment}', 'deleteSegment')->middleware('izin:contacts.edit')->name('contacts.segments.delete');
        Route::get('belanja-lagi', 'repeat')->name('contacts.repeat');
        Route::get('{contact}', 'show')->whereNumber('contact')->name('contacts.show');
        Route::put('{contact}', 'update')->middleware('izin:contacts.edit')->name('contacts.update');
        Route::post('{contact}/aksi', 'act')->middleware('izin:contacts.edit')->name('contacts.act');
        Route::delete('{contact}', 'destroy')->middleware('izin:contacts.delete')->name('contacts.destroy');
    });
    Route::post('catatan/{type}/{id}', [C\ContactController::class, 'note'])->name('notes.store');
    Route::delete('catatan/{note}', [C\ContactController::class, 'deleteNote'])->name('notes.destroy');
    Route::post('lampiran/{type}/{id}', [C\ContactController::class, 'attach'])->name('files.store');

    Route::prefix('perusahaan')->middleware('izin:contacts.view')->controller(C\CompanyController::class)->group(function () {
        Route::get('/', 'index')->name('companies.index');
        Route::get('{company}', 'show')->name('companies.show');
        Route::post('/', 'store')->middleware('izin:contacts.edit')->name('companies.store');
        Route::put('{company}', 'update')->middleware('izin:contacts.edit')->name('companies.update');
        Route::delete('{company}', 'destroy')->middleware('izin:contacts.delete')->name('companies.destroy');
    });

    Route::prefix('deal')->middleware('izin:deals.view')->controller(C\DealController::class)->group(function () {
        Route::get('/', 'index')->name('deals.index');
        Route::post('/', 'store')->middleware('izin:deals.edit')->name('deals.store');
        Route::get('pipeline', 'pipelines')->middleware('izin:settings.manage')->name('deals.pipelines');
        Route::post('pipeline', 'savePipeline')->middleware('izin:settings.manage')->name('deals.pipelines.save');
        Route::delete('pipeline/{pipeline}', 'deletePipeline')->middleware('izin:settings.manage')->name('deals.pipelines.delete');
        Route::get('{deal}', 'show')->whereNumber('deal')->name('deals.show');
        Route::put('{deal}', 'update')->middleware('izin:deals.edit')->name('deals.update');
        Route::post('{deal}/pindah', 'move')->middleware('izin:deals.edit')->name('deals.move');
        Route::post('{deal}/tutup', 'close')->middleware('izin:deals.edit')->name('deals.close');
        Route::post('{deal}/barang', 'items')->middleware('izin:deals.edit')->name('deals.items');
        Route::post('{deal}/kredit', 'splits')->middleware('izin:deals.edit')->name('deals.splits');
        Route::post('{deal}/kredit', 'splits')->middleware('izin:deals.edit')->name('deals.splits');
        Route::delete('{deal}', 'destroy')->middleware('izin:deals.edit')->name('deals.destroy');
    });

    Route::prefix('penawaran')->middleware('izin:deals.view')->controller(C\QuoteController::class)->group(function () {
        Route::get('/', 'index')->name('quotes.index');
        Route::get('baru', 'create')->middleware('izin:deals.edit')->name('quotes.create');
        Route::post('/', 'store')->middleware('izin:deals.edit')->name('quotes.store');
        Route::get('{quote}', 'edit')->name('quotes.edit');
        Route::put('{quote}', 'update')->middleware('izin:deals.edit')->name('quotes.update');
        Route::post('{quote}/aksi', 'act')->middleware('izin:deals.edit')->name('quotes.act');
        Route::delete('{quote}', 'destroy')->middleware('izin:deals.edit')->name('quotes.destroy');
    });

    Route::prefix('tugas')->controller(C\TaskController::class)->group(function () {
        Route::get('/', 'index')->name('tasks.index');
        Route::post('/', 'store')->name('tasks.store');
        Route::put('{task}', 'update')->name('tasks.update');
        Route::post('{task}/selesai', 'finish')->name('tasks.done');
        Route::delete('{task}', 'destroy')->name('tasks.destroy');
        Route::get('kalender.ics', 'ics')->name('tasks.ics');
    });

    Route::prefix('halaman')->middleware('izin:campaigns.view')->controller(C\SitePageController::class)->group(function () {
        Route::get('/', 'index')->name('site.index');
        Route::middleware('izin:campaigns.send')->group(function () {
            Route::post('/', 'store')->name('site.store');
            Route::post('gambar', 'image')->name('site.image');
            Route::get('situs', 'site')->name('site.config');
            Route::post('situs', 'saveSite');
            Route::get('{page}', 'edit')->whereNumber('page')->name('site.edit');
            Route::put('{page}', 'update')->name('site.update');
            Route::post('{page}/pratinjau', 'preview')->name('site.preview');
            Route::post('{page}/salin', 'copy')->name('site.copy');
            Route::delete('{page}', 'destroy')->name('site.destroy');
        });
    });
    Route::prefix('forum')->middleware('izin:kb.edit')->controller(C\ForumController::class)->group(function () {
        Route::get('/', 'index')->name('forum.index');
        Route::get('{topic}', 'show')->whereNumber('topic')->name('forum.show');
        Route::post('{topic}/balas', 'reply')->name('forum.reply');
        Route::post('{topic}', 'act')->name('forum.act');
    });
    Route::prefix('kelas')->middleware('izin:commerce.edit')->controller(C\CourseController::class)->group(function () {
        Route::get('/', 'index')->name('courses.index');
        Route::post('/', 'store')->name('courses.store');
        Route::get('{course}', 'edit')->whereNumber('course')->name('courses.edit');
        Route::put('{course}', 'update')->name('courses.update');
        Route::delete('{course}', 'destroy')->name('courses.destroy');
        Route::post('{course}/pelajaran', 'lesson')->name('courses.lesson');
        Route::post('{course}/urutan', 'order')->name('courses.order');
        Route::delete('{course}/pelajaran/{lesson}', 'deleteLesson')->name('courses.lesson.delete');
        Route::post('{course}/peserta', 'enroll')->name('courses.enroll');
    });
    Route::prefix('aplikasi')->middleware('izin:settings.manage')->controller(C\AppStoreController::class)->group(function () {
        Route::get('/', 'index')->name('apps.index');
        Route::get('{key}', 'show')->name('apps.show');
        Route::post('{key}', 'save')->name('apps.save');
        Route::post('{key}/aksi', 'act')->middleware('throttle:20,1')->name('apps.act');
        Route::delete('{key}', 'destroy')->name('apps.destroy');
    });
    Route::prefix('langganan')->middleware('izin:commerce.view')->controller(C\SubscriptionController::class)->group(function () {
        Route::get('/', 'index')->name('subscriptions.index');
        Route::post('/', 'store')->middleware('izin:commerce.edit')->name('subscriptions.store');
        Route::post('{subscription}', 'act')->middleware('izin:commerce.edit')->name('subscriptions.act');
    });
    Route::prefix('operator')->controller(C\OperatorController::class)->group(function () {
        Route::get('/', 'index')->name('operator.index');
        Route::post('paket', 'savePlan')->name('operator.plan');
        Route::put('paket/{plan}', 'savePlan')->name('operator.plan.update');
        Route::delete('paket/{plan}', 'deletePlan')->name('operator.plan.delete');
        Route::post('ruang/{workspace}', 'assign')->name('operator.assign');
        Route::post('notifikasi', 'push')->name('operator.push');
    });
    Route::prefix('kunjungan')->middleware('izin:deals.view')->controller(C\VisitController::class)->group(function () {
        Route::get('/', 'index')->name('visits.index');
        Route::post('/', 'plan')->name('visits.plan');
        Route::get('rute', 'route')->name('visits.route');
        Route::post('masuk', 'checkIn')->name('visits.in');
        Route::post('{visit}/keluar', 'checkOut')->name('visits.out');
    });

    Route::prefix('formulir')->middleware('izin:campaigns.view')->controller(C\FormController::class)->group(function () {
        Route::get('/', 'index')->name('forms.index');
        Route::post('/', 'store')->middleware('izin:campaigns.send')->name('forms.store');
        Route::get('{form}', 'edit')->name('forms.edit');
        Route::put('{form}', 'update')->middleware('izin:campaigns.send')->name('forms.update');
        Route::delete('{form}', 'destroy')->middleware('izin:campaigns.send')->name('forms.destroy');
    });

    Route::prefix('formulir-wa')->middleware('izin:campaigns.view')->controller(C\WaFormController::class)->group(function () {
        Route::get('/', 'index')->name('wa-forms.index');
        Route::post('/', 'store')->middleware('izin:campaigns.send')->name('wa-forms.store');
        Route::get('{waForm}', 'edit')->name('wa-forms.edit');
        Route::put('{waForm}', 'update')->middleware('izin:campaigns.send')->name('wa-forms.update');
        Route::post('{waForm}/terbit', 'publish')->middleware('izin:campaigns.send')->name('wa-forms.publish');
        Route::delete('{waForm}', 'destroy')->middleware('izin:campaigns.send')->name('wa-forms.destroy');
    });

    Route::prefix('grup-wa')->middleware('izin:campaigns.view')->controller(C\WaGroupController::class)->group(function () {
        Route::get('/', 'index')->name('wa-groups.index');
        Route::post('/', 'store')->middleware('izin:campaigns.send')->name('wa-groups.store');
        Route::get('{group}/buka', 'open')->middleware('izin:inbox.view')->name('wa-groups.open');
        Route::post('{group}', 'act')->middleware('izin:campaigns.send')->name('wa-groups.act');
    });

    Route::prefix('tiket')->middleware('izin:tickets.view')->controller(C\TicketController::class)->group(function () {
        Route::get('/', 'index')->name('tickets.index');
        Route::post('/', 'store')->name('tickets.store');
        Route::post('massal', 'bulk')->name('tickets.bulk');
        Route::get('{ticket}', 'show')->name('tickets.show');
        Route::put('{ticket}', 'update')->name('tickets.update');
        Route::post('{ticket}/balas', 'reply')->name('tickets.reply');
        Route::delete('{ticket}', 'destroy')->middleware('izin:inbox.delete')->name('tickets.destroy');
    });

    Route::prefix('artikel')->middleware('izin:kb.edit')->controller(C\KbController::class)->group(function () {
        Route::get('/', 'index')->name('kb.index');
        Route::get('baru', 'edit')->name('kb.create');
        Route::post('/', 'save')->name('kb.store');
        Route::get('{article}', 'edit')->name('kb.edit');
        Route::put('{article}', 'save')->name('kb.update');
        Route::delete('{article}', 'destroy')->name('kb.destroy');
    });

    Route::get('survei', [C\SurveyController::class, 'index'])->middleware('izin:reports.view')->name('surveys.index');
    Route::post('survei/{response}/catatan', [C\SurveyController::class, 'review'])->middleware('izin:reports.view')->name('surveys.review');

    Route::prefix('mutu')->middleware('izin:qa.review')->controller(C\QaController::class)->group(function () {
        Route::get('/', 'index')->name('qa.index');
        Route::post('nilai-massal', 'auto')->name('qa.auto');
        Route::post('{conversation}', 'store')->name('qa.store');
    });

    Route::prefix('telepon')->middleware('izin:calls.use')->group(function () {
        Route::controller(C\PhoneController::class)->group(function () {
            Route::get('aplikasi', 'app')->name('phone.app');
            Route::post('siap', 'ready')->name('phone.ready');
            Route::get('keadaan', 'state')->name('phone.state');
            Route::post('mode', 'mode')->name('phone.mode');
            Route::post('token', 'token')->name('phone.token');
            Route::post('panggil', 'dial')->name('phone.dial');
            Route::post('angkat/{leg}', 'answer')->whereNumber('leg')->name('phone.answer');
            Route::post('tolak/{leg}', 'decline')->whereNumber('leg')->name('phone.decline');
            Route::post('tutup', 'leave')->name('phone.leave');
            Route::post('tahan', 'hold')->name('phone.hold');
            Route::get('tujuan', 'targets')->name('phone.targets');
            Route::post('alihkan', 'transfer')->name('phone.transfer');
            Route::post('izin-wa/{conversation}', 'permission')->whereNumber('conversation');
            Route::post('hasil/{uuid}', 'result')->whereUuid('uuid')->name('phone.result');
            Route::post('rekam/{uuid}', 'record')->whereUuid('uuid')->name('phone.record');
            Route::post('pantau/{uuid}', 'monitor')->whereUuid('uuid')->middleware('izin:calls.monitor');
            Route::get('latihan', 'simulator')->name('phone.sim');
            Route::get('latihan/keadaan', 'peek');
            Route::post('latihan/whatsapp', 'whatsapp');
            Route::post('latihan/pelanggan/{uuid}', 'customer')->whereUuid('uuid');
            Route::post('latihan/langkah/{step}/{call?}/{leg?}', 'step')->name('phone.sim.step');
        });
        Route::controller(C\CallController::class)->group(function () {
            Route::get('/', 'index')->name('calls.index');
            Route::post('/', 'store')->name('calls.store');
            Route::get('daftar', 'dialers')->name('calls.dialers');
            Route::post('daftar', 'storeDialer');
            Route::get('daftar/{dialer}', 'dialer')->name('calls.dialer');
            Route::post('daftar/{dialer}', 'dialerAct');
            Route::middleware('izin:calls.monitor')->group(function () {
                Route::get('pantau', 'board')->name('calls.board');
                Route::get('pantau/data', 'boardJson');
                Route::get('laporan', 'report')->name('calls.report');
            });
            Route::middleware('izin:settings.manage')->group(function () {
                Route::get('atur', 'setup')->name('calls.setup');
                Route::post('atur/masuk', 'saveEntry')->name('calls.entry');
                Route::post('atur/nomor-twilio', 'sync')->name('calls.sync');
                Route::post('atur/menu/{id?}', 'saveMenu')->whereNumber('id')->name('calls.menu');
                Route::post('atur/antrean/{id?}', 'saveQueue')->whereNumber('id')->name('calls.queue');
                Route::post('atur/nomor/{id?}', 'saveNumber')->whereNumber('id')->name('calls.number');
                Route::delete('atur/{what}/{id}', 'remove')->whereNumber('id')->name('calls.remove');
            });
            Route::get('{call}', 'show')->whereNumber('call')->name('calls.show');
            Route::get('{call}/suara/{what}', 'audio')->whereNumber('call')->whereIn('what', ['rekaman', 'pesan'])->name('calls.audio');
            Route::put('{call}', 'update')->whereNumber('call')->name('calls.update');
        });
    });

    Route::middleware('izin:commerce.view')->group(function () {
        Route::prefix('produk')->controller(C\ProductController::class)->group(function () {
            Route::get('/', 'index')->name('products.index');
            Route::post('/', 'save')->middleware('izin:commerce.edit')->name('products.store');
            Route::post('impor', 'import')->middleware('izin:commerce.edit')->name('products.import');
            Route::put('{product}', 'save')->middleware('izin:commerce.edit')->name('products.update');
            Route::delete('{product}', 'destroy')->middleware('izin:commerce.edit')->name('products.destroy');
        });
        Route::prefix('gudang')->controller(C\StockController::class)->group(function () {
            Route::get('/', 'index')->name('stock.index');
            Route::middleware('izin:commerce.edit')->group(function () {
                Route::post('/', 'warehouse')->name('stock.warehouse');
                Route::put('{warehouse}', 'warehouse')->name('stock.warehouse.update');
                Route::post('ubah', 'adjust')->name('stock.adjust');
                Route::post('pindah', 'transfer')->name('stock.transfer');
            });
        });
        Route::prefix('marketplace')->controller(C\MarketController::class)->group(function () {
            Route::get('/', 'index')->name('market.index');
            Route::post('{channel}', 'act')->middleware('izin:commerce.edit')->name('market.act');
            Route::post('barang/{link}', 'link')->middleware('izin:commerce.edit')->name('market.link');
        });
        Route::prefix('pesanan')->controller(C\OrderController::class)->group(function () {
            Route::get('/', 'index')->name('orders.index');
            Route::get('label', 'labels')->name('orders.labels');
            Route::get('baru', 'create')->middleware('izin:commerce.edit')->name('orders.create');
            Route::post('/', 'store')->middleware('izin:commerce.edit')->name('orders.store');
            Route::get('{order}', 'show')->name('orders.show');
            Route::post('{order}/aksi', 'act')->middleware('izin:commerce.edit')->name('orders.act');
            Route::post('bayar/{payment}', 'verify')->middleware('izin:payments.verify')->name('orders.verify');
        });
        Route::prefix('jadwal-booking')->controller(C\BookingController::class)->group(function () {
            Route::get('/', 'index')->name('bookings.index');
            Route::post('/', 'store')->middleware('izin:commerce.edit')->name('bookings.store');
            Route::post('{booking}', 'status')->middleware('izin:commerce.edit')->name('bookings.status');
        });
        Route::get('loyalti', [C\LoyaltyController::class, 'index'])->name('loyalty.index');
        Route::post('loyalti', [C\LoyaltyController::class, 'save'])->middleware('izin:settings.manage')->name('loyalty.save');
        Route::post('loyalti/tukar', [C\LoyaltyController::class, 'redeem'])->middleware('izin:commerce.edit')->name('loyalty.redeem');
    });

    Route::prefix('broadcast')->middleware('izin:campaigns.view')->controller(C\CampaignController::class)->group(function () {
        Route::get('/', 'index')->name('campaigns.index');
        Route::get('baru', 'create')->middleware('izin:campaigns.send')->name('campaigns.create');
        Route::post('/', 'save')->middleware('izin:campaigns.send')->name('campaigns.store');
        Route::post('perkiraan', 'estimate')->middleware('izin:campaigns.send')->name('campaigns.estimate');
        Route::post('tulis', 'write')->middleware('izin:campaigns.send')->name('campaigns.write');
        Route::get('{campaign}', 'show')->name('campaigns.show');
        Route::get('{campaign}/ubah', 'create')->middleware('izin:campaigns.send')->name('campaigns.edit');
        Route::put('{campaign}', 'save')->middleware('izin:campaigns.send')->name('campaigns.update');
        Route::post('{campaign}/aksi', 'act')->middleware('izin:campaigns.send')->name('campaigns.act');
        Route::delete('{campaign}', 'destroy')->middleware('izin:campaigns.send')->name('campaigns.destroy');
    });
    Route::prefix('template')->middleware('izin:campaigns.view')->controller(C\TemplateController::class)->group(function () {
        Route::get('/', 'index')->name('templates.index');
        Route::post('/', 'save')->middleware('izin:campaigns.send')->name('templates.store');
        Route::post('sinkron', 'sync')->middleware('izin:campaigns.send')->name('templates.sync');
        Route::post('gambar', 'image')->middleware('izin:campaigns.send')->name('templates.image');
        Route::put('{template}', 'save')->middleware('izin:campaigns.send')->name('templates.update');
        Route::post('{template}/ajukan', 'submit')->middleware('izin:campaigns.send')->name('templates.submit');
        Route::delete('{template}', 'destroy')->middleware('izin:campaigns.send')->name('templates.destroy');
    });

    Route::middleware('izin:automation.edit')->group(function () {
        Route::prefix('otomasi')->controller(C\AutomationController::class)->group(function () {
            Route::get('/', 'index')->name('automation.index');
            Route::get('baru', 'edit')->name('automation.create');
            Route::post('/', 'save')->name('automation.store');
            Route::get('{rule}', 'edit')->name('automation.edit');
            Route::put('{rule}', 'save')->name('automation.update');
            Route::post('{rule}/saklar', 'toggle')->name('automation.toggle');
            Route::delete('{rule}', 'destroy')->name('automation.destroy');
        });
        Route::prefix('alur')->controller(C\FlowController::class)->group(function () {
            Route::get('/', 'index')->name('flows.index');
            Route::post('/', 'store')->name('flows.store');
            Route::get('{flow}', 'edit')->name('flows.edit');
            Route::put('{flow}', 'update')->name('flows.update');
            Route::post('{flow}/terbit', 'publish')->name('flows.publish');
            Route::post('{flow}/versi/{version}', 'restore')->name('flows.restore');
            Route::post('{flow}/saklar', 'toggle')->name('flows.toggle');
            Route::delete('{flow}', 'destroy')->name('flows.destroy');
        });
        Route::prefix('ai')->controller(C\AiController::class)->group(function () {
            Route::get('/', 'index')->name('ai.index');
            Route::post('agen', 'saveAgent')->name('ai.agents.store');
            Route::get('agen/{agent}', 'agent')->name('ai.agent');
            Route::put('agen/{agent}', 'saveAgent')->name('ai.agents.update');
            Route::delete('agen/{agent}', 'deleteAgent')->name('ai.agents.destroy');
            Route::post('agen/{agent}/coba', 'simulate')->name('ai.simulate');
            Route::post('agen/{agent}/uji', 'saveTest')->name('ai.tests.store');
            Route::post('agen/{agent}/uji/jalankan', 'runTests')->name('ai.tests.run');
            Route::delete('uji/{test}', 'deleteTest')->name('ai.tests.destroy');
            Route::get('pengetahuan', 'knowledge')->name('ai.knowledge');
            Route::post('pengetahuan', 'saveSource')->name('ai.sources.store');
            Route::put('pengetahuan/{source}', 'saveSource')->name('ai.sources.update');
            Route::delete('pengetahuan/{source}', 'deleteSource')->name('ai.sources.destroy');
            Route::post('pertanyaan/{question}', 'question')->name('ai.questions');
            Route::get('log', 'logs')->name('ai.logs');
            Route::post('kunci', 'provider')->middleware('izin:settings.manage')->name('ai.provider');
        Route::post('suara', 'voice')->middleware('izin:settings.manage')->name('ai.voice');
        });
    });
    Route::post('ai/tindakan/{action}', [C\AiController::class, 'decide'])->middleware('izin:ai.approve')->name('ai.decide');

    Route::prefix('laporan')->middleware('izin:reports.view')->controller(C\ReportController::class)->group(function () {
        Route::get('tanya', 'ask')->middleware('throttle:40,1')->name('reports.ask');
        Route::get('/', 'index')->name('reports.index');
        Route::get('kustom', 'custom')->name('reports.custom');
        Route::post('kustom', 'saveCustom')->name('reports.custom.save');
        Route::delete('kustom/{report}', 'deleteCustom')->name('reports.custom.delete');
        Route::get('ekspor/{type}', 'export')->name('reports.export');
        Route::get('{tab}', 'index')->name('reports.tab');
    });

    Route::prefix('kanal')->middleware('izin:settings.manage')->controller(C\ChannelController::class)->group(function () {
        Route::get('/', 'index')->name('channels.index');
        Route::get('baru/{type}', 'create')->name('channels.create');
        Route::post('/', 'store')->name('channels.store');
        Route::get('oauth/balik', 'oauth')->name('channels.oauth');
        Route::get('{channel}', 'edit')->name('channels.edit');
        Route::post('{channel}/hubungkan', 'connect')->name('channels.connect');
        Route::put('{channel}', 'update')->name('channels.update');
        Route::post('{channel}/uji', 'test')->name('channels.test');
        Route::post('{channel}/riwayat', 'coexist')->name('channels.coexist');
        Route::post('{channel}/panggilan', 'calling')->name('channels.calling');
        Route::delete('{channel}', 'destroy')->name('channels.destroy');
    });

    Route::prefix('kelola/{resource}')->controller(C\ResourceController::class)->group(function () {
        Route::get('/', 'index')->name('kelola.index');
        Route::post('/', 'save')->name('kelola.store');
        Route::put('{id}', 'save')->name('kelola.update');
        Route::delete('{id}', 'destroy')->name('kelola.destroy');
    });

    Route::get('pengaturan', [C\SettingController::class, 'index'])->name('settings.index');
    Route::middleware('izin:settings.manage')->group(function () {
        Route::get('pengaturan/{section}', [C\SettingController::class, 'show'])->name('settings.show');
        Route::post('pengaturan/{section}', [C\SettingController::class, 'save'])->name('settings.save');
        Route::get('integrasi', [C\IntegrationController::class, 'index'])->name('integrations.index');
        Route::post('integrasi/token', [C\IntegrationController::class, 'token'])->name('integrations.token');
        Route::delete('integrasi/token/{token}', [C\IntegrationController::class, 'revoke'])->name('integrations.revoke');
        Route::get('integrasi/dokumentasi', [C\IntegrationController::class, 'docs'])->name('integrations.docs');
        Route::get('integrasi/log', [C\IntegrationController::class, 'logs'])->name('integrations.logs');
    });
    Route::middleware('izin:team.manage')->controller(C\TeamController::class)->group(function () {
        Route::get('anggota', 'index')->name('team.index');
        Route::post('anggota', 'store')->name('team.store');
        Route::put('anggota/{id}', 'update')->name('team.update');
        Route::post('anggota/{id}/sandi', 'resetPassword')->name('team.password');
        Route::get('peran', 'roles')->name('team.roles');
        Route::post('peran', 'saveRole')->name('team.roles.store');
        Route::put('peran/{role}', 'saveRole')->name('team.roles.update');
        Route::delete('peran/{role}', 'deleteRole')->name('team.roles.destroy');
    });
    Route::get('audit', [C\SettingController::class, 'audit'])->middleware('izin:audit.view')->name('audit.index');
});
