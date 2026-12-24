<?php

use App\Services\Scheduler;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('crm:tick', function () {
    foreach (Scheduler::minute() as $line) {
        $this->info($line);
    }
})->purpose('Pekerjaan tiap menit: pesan terjadwal, broadcast, SLA, otomasi, email masuk');

Artisan::command('crm:harian', fn () => Scheduler::daily())->purpose('Pekerjaan harian: ulang tahun, belanja lagi, skor kesehatan, laporan email');
Artisan::command('crm:token', fn () => Scheduler::shortTokens())->purpose('Perbarui token kanal yang umurnya pendek');

Artisan::command('crm:vapid', function () {
    $k = Minishlink\WebPush\VAPID::createVapidKeys();
    $this->line('VAPID_PUBLIC_KEY='.$k['publicKey']);
    $this->line('VAPID_PRIVATE_KEY='.$k['privateKey']);
})->purpose('Buat kunci notifikasi push untuk .env');

Schedule::command('crm:tick')->everyMinute()->withoutOverlapping(10);
Schedule::command('crm:harian')->dailyAt('07:00')->timezone('Asia/Jakarta');
Schedule::command('crm:token')->everyThreeHours();
