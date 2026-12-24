<?php

return [
    // Versi Graph API Meta. Ganti di .env bila Meta merilis versi baru.
    'graph_version' => env('META_GRAPH_VERSION', 'v26.0'),
    // Pendaftaran akun baru dari halaman depan.
    'registration' => (bool) env('ALLOW_REGISTRATION', true),
    // Tombol masuk sebagai pengguna contoh. Matikan di server yang dipakai sungguhan.
    'demo_login' => (bool) env('SHOW_DEMO_LOGIN', env('APP_ENV') === 'local'),
    // Alamat proxy di depan server, dipisah koma, atau * bila semua permintaan lewat proxy hosting.
    'trusted_proxies' => env('TRUSTED_PROXIES', '127.0.0.1'),
    'app_version' => '1.0.0',
];
