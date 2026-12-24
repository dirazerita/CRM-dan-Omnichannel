<?php

return [
    // Versi Graph API Meta. Ganti di .env bila Meta merilis versi baru.
    'graph_version' => env('META_GRAPH_VERSION', 'v26.0'),
    // Pendaftaran akun baru dari halaman depan.
    'registration' => (bool) env('ALLOW_REGISTRATION', true),
    'app_version' => '1.0.0',
];
