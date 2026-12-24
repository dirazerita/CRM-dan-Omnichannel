<?php

namespace App\Omni;

use App\Models\Channel;
use App\Omni\Drivers;

/** Katalog kanal: identitas, kolom kunci, langkah pendaftaran, dan batas tiap kanal. */
class ChannelTypes
{
    public static function all(): array
    {
        static $all;

        return $all ??= [
            'whatsapp' => [
                'label' => 'WhatsApp Cloud API', 'short' => 'WhatsApp', 'icon' => 'whatsapp', 'color' => '#1fa855', 'group' => 'Chat',
                'driver' => Drivers\WhatsAppCloud::class, 'window' => 24, 'buttons' => 3, 'list' => true, 'file' => true, 'templates' => true, 'read' => true, 'official' => true,
                'desc' => 'WhatsApp Business resmi dari Meta: pesan, tombol, daftar, template, katalog, dan iklan klik ke WhatsApp.',
                'fields' => [
                    ['phone_number_id', 'Phone number ID', 'text', true, 'Di Meta for Developers, menu WhatsApp > API Setup.'],
                    ['waba_id', 'WhatsApp Business Account ID', 'text', true, 'Dipakai untuk mengambil dan mengirim template.'],
                    ['access_token', 'Access token permanen', 'password', true, 'Buat lewat System User dengan izin whatsapp_business_messaging dan whatsapp_business_management.'],
                    ['app_secret', 'App secret', 'password', true, 'App Settings > Basic. Untuk memeriksa keaslian webhook.'],
                    ['catalog_id', 'Catalog ID', 'text', false, 'Isi bila memakai katalog WhatsApp.'],
                ],
                'steps' => ['Buat Meta Business Portfolio dan aplikasi di developers.facebook.com dengan kasus penggunaan WhatsApp.', 'Tambahkan nomor yang belum aktif di WhatsApp biasa, lalu verifikasi OTP.', 'Buat System User dan token permanen dengan dua izin WhatsApp.', 'Isi metode pembayaran di Meta. Sejak 1 Oktober 2026 balasan biasa juga ditagih setelah 1.000 pesan per nomor per bulan.', 'Pasang URL webhook dan verify token di bawah, lalu langganan field messages dan message_template_status_update.', 'Verifikasi bisnis agar batas kirim naik dari 250 ke 2.000 pelanggan per hari.'],
            ],
            'fonnte' => [
                'label' => 'WhatsApp via Fonnte', 'short' => 'WA Fonnte', 'icon' => 'whatsapp', 'color' => '#128c7e', 'group' => 'Chat',
                'driver' => Drivers\Fonnte::class, 'window' => null, 'buttons' => 0, 'file' => true, 'official' => false,
                'desc' => 'Gateway WhatsApp tidak resmi (scan QR). Murah dan cepat, tetapi nomor bisa diblokir WhatsApp.',
                'fields' => [['token', 'Token device', 'password', true, 'Dasbor Fonnte > Device > Token.']],
                'steps' => ['Daftar di fonnte.com, tambahkan device, lalu scan QR dari WhatsApp.', 'Salin token device ke sini.', 'Tempel URL webhook di pengaturan device dan nyalakan autoread.'],
                'warning' => 'Tidak disahkan oleh Meta. Nomor Anda berisiko diblokir, terutama untuk broadcast.',
            ],
            'wablas' => [
                'label' => 'WhatsApp via Wablas', 'short' => 'WA Wablas', 'icon' => 'whatsapp', 'color' => '#2c7a5b', 'group' => 'Chat',
                'driver' => Drivers\Wablas::class, 'window' => null, 'buttons' => 0, 'file' => true, 'official' => false,
                'desc' => 'Gateway WhatsApp tidak resmi (scan QR) dengan server per pelanggan.',
                'fields' => [['base_url', 'Alamat server', 'text', true, 'Contoh: https://pati.wablas.com'], ['token', 'Token', 'password', true, 'Dasbor Wablas > Device > Settings.'], ['secret_key', 'Secret key', 'password', true, 'Dasbor Wablas > Device > Settings.']],
                'steps' => ['Daftar di wablas.com, pilih server, tambah device, lalu scan QR.', 'Salin alamat server, token, dan secret key.', 'Tempel URL webhook di pengaturan device.'],
                'warning' => 'Tidak disahkan oleh Meta. Format webhook Wablas belum bisa dicek di dokumen resminya, jadi uji dulu dengan satu pesan.',
            ],
            'messenger' => [
                'label' => 'Facebook Messenger', 'short' => 'Messenger', 'icon' => 'messenger', 'color' => '#0a7cff', 'group' => 'Chat',
                'driver' => Drivers\Messenger::class, 'window' => 24, 'buttons' => 13, 'file' => true, 'read' => true, 'comments' => true, 'human_agent' => true, 'official' => true,
                'desc' => 'Pesan halaman Facebook dan komentar postingan dalam satu inbox.',
                'fields' => [['page_id', 'Page ID', 'text', true, 'Halaman Facebook > Tentang.'], ['access_token', 'Page access token', 'password', true, 'Token halaman berumur panjang.'], ['app_secret', 'App secret', 'password', true, 'App Settings > Basic.']],
                'steps' => ['Buat aplikasi di developers.facebook.com dan hubungkan halaman Facebook.', 'Ajukan App Review untuk pages_messaging, pages_manage_metadata, pages_read_engagement, dan pages_manage_engagement.', 'Pasang URL webhook, langganan messages, messaging_postbacks, message_deliveries, message_reads, message_echoes, dan feed.'],
            ],
            'instagram' => [
                'label' => 'Instagram', 'short' => 'Instagram', 'icon' => 'instagram', 'color' => '#d62976', 'group' => 'Chat',
                'driver' => Drivers\Instagram::class, 'window' => 24, 'buttons' => 13, 'file' => false, 'read' => true, 'comments' => true, 'human_agent' => true, 'official' => true,
                'desc' => 'DM, balasan story, dan komentar Instagram. Mendukung balas komentar lalu lanjut ke DM.',
                'fields' => [['ig_id', 'Instagram account ID', 'text', true, 'ID akun profesional Instagram.'], ['access_token', 'Access token', 'password', true, 'Token Instagram Login (60 hari, diperpanjang otomatis).'], ['app_secret', 'Instagram app secret', 'password', true, 'Menu Instagram > API setup with Instagram login.']],
                'steps' => ['Ubah akun Instagram menjadi Business atau Creator.', 'Di aplikasi Instagram, izinkan akses pesan untuk alat terhubung.', 'Buat aplikasi di developers.facebook.com, tambahkan Instagram Login, lalu ajukan App Review untuk instagram_business_manage_messages dan instagram_business_manage_comments.', 'Pasang URL webhook dan langganan messages, messaging_postbacks, messaging_seen, dan comments.'],
            ],
            'telegram' => [
                'label' => 'Telegram Bot', 'short' => 'Telegram', 'icon' => 'telegram', 'color' => '#2aabee', 'group' => 'Chat',
                'driver' => Drivers\Telegram::class, 'window' => null, 'buttons' => 20, 'file' => true, 'official' => true,
                'desc' => 'Bot Telegram gratis tanpa peninjauan. Paling cepat dipasang.',
                'fields' => [['token', 'Token bot', 'password', true, 'Kirim /newbot ke @BotFather di Telegram.']],
                'steps' => ['Buka @BotFather di Telegram, kirim /newbot, lalu salin tokennya.', 'Simpan di sini lalu tekan Uji koneksi. Webhook dipasang otomatis.'],
            ],
            'line' => [
                'label' => 'LINE Official Account', 'short' => 'LINE', 'icon' => 'line', 'color' => '#06c755', 'group' => 'Chat',
                'driver' => Drivers\Line::class, 'window' => null, 'buttons' => 13, 'file' => false, 'official' => true,
                'desc' => 'Pesan LINE. Balasan cepat memakai kuota gratis, pesan dorong memakai kuota akun.',
                'fields' => [['access_token', 'Channel access token', 'password', true, 'LINE Developers Console > Messaging API.'], ['channel_secret', 'Channel secret', 'password', true, 'LINE Developers Console > Basic settings.']],
                'steps' => ['Buat LINE Official Account dan nyalakan Messaging API.', 'Salin channel secret dan token jangka panjang dari LINE Developers Console.', 'Pasang URL webhook, nyalakan Use webhook, dan matikan balasan otomatis bawaan LINE.'],
            ],
            'viber' => [
                'label' => 'Viber', 'short' => 'Viber', 'icon' => 'viber', 'color' => '#7360f2', 'group' => 'Chat',
                'driver' => Drivers\Viber::class, 'window' => null, 'buttons' => 10, 'file' => true, 'read' => true, 'official' => true,
                'desc' => 'Bot Viber. Bot baru hanya bisa dibuat lewat mitra Viber dan berbayar bulanan.',
                'fields' => [['token', 'Auth token', 'password', true, 'Dari panel admin bot Viber.'], ['sender_name', 'Nama pengirim', 'text', true, 'Maksimal 28 huruf.']],
                'steps' => ['Ajukan bot lewat mitra resmi Viber (biaya sekitar EUR 115 per bulan per bot).', 'Salin auth token, lalu tekan Uji koneksi. Webhook dipasang otomatis.'],
            ],
            'tiktok' => [
                'label' => 'TikTok DM', 'short' => 'TikTok', 'icon' => 'tiktok', 'color' => '#111827', 'group' => 'Chat',
                'driver' => Drivers\TikTok::class, 'window' => 48, 'buttons' => 0, 'file' => false, 'read' => true, 'official' => true,
                'desc' => 'DM akun TikTok Business. Pelanggan harus menulis lebih dulu; jendela 48 jam, maksimal 10 pesan.',
                'fields' => [['business_id', 'Business ID (open_id)', 'text', true, ''], ['access_token', 'Access token', 'password', true, 'Berlaku 1 hari, diperbarui otomatis bila refresh token diisi.'], ['refresh_token', 'Refresh token', 'password', false, ''], ['client_id', 'App ID', 'text', true, ''], ['app_secret', 'App secret', 'password', true, '']],
                'steps' => ['Ubah akun TikTok menjadi Business dan izinkan DM dari semua orang.', 'Daftar di TikTok API for Business dan ajukan akses Business Messaging API.', 'Isi kunci di sini lalu tekan Uji koneksi.'],
                'warning' => 'Dokumen resminya tidak bisa kami baca, jadi format mengikuti integrasi sumber terbuka. Uji sebelum dipakai.',
            ],
            'x' => [
                'label' => 'DM X (Twitter)', 'short' => 'X', 'icon' => 'x-logo', 'color' => '#0f1419', 'group' => 'Chat',
                'driver' => Drivers\XDm::class, 'window' => null, 'buttons' => 0, 'file' => false, 'official' => true, 'oauth' => true,
                'desc' => 'DM akun X. X menagih setiap DM yang masuk dan keluar.',
                'fields' => [['client_id', 'OAuth 2.0 Client ID', 'text', true, 'X Developer Console, bagian Keys and tokens.'], ['client_secret', 'OAuth 2.0 Client Secret', 'password', true, ''], ['bearer', 'Bearer token aplikasi', 'password', true, 'Untuk mendaftarkan webhook.']],
                'steps' => ['Buat aplikasi di console.x.com dan isi saldo pemakaian API.', 'Nyalakan OAuth 2.0 jenis Web App, izin Read, write, and Direct Messages, lalu tempel alamat balik yang tampil di halaman kanal ini.', 'Simpan kanal, tekan Hubungkan akun, lalu tekan Uji sambungan supaya webhook terdaftar.'],
                'warning' => 'Mulai 1 Januari 2027 DM antar akun yang memakai X Chat terenkripsi ujung ke ujung dan tidak bisa dibaca lewat jalur ini. Yang masuk hanya DM biasa.',
            ],
            'wechat' => [
                'label' => 'WeChat Official Account', 'short' => 'WeChat', 'icon' => 'message-circle-more', 'color' => '#07c160', 'group' => 'Chat',
                'driver' => Drivers\WeChat::class, 'window' => 48, 'buttons' => 0, 'file' => true, 'official' => true,
                'desc' => 'Pesan akun resmi WeChat. Paling banyak lima balasan dalam 48 jam setelah pelanggan menulis.',
                'fields' => [['app_id', 'AppID', 'text', true, 'WeChat Official Accounts Platform, Basic Configuration.'], ['app_secret', 'AppSecret', 'password', true, ''], ['token', 'Token', 'password', true, 'Huruf dan angka pilihan Anda, 3 sampai 32 karakter. Isi sama persis di WeChat.']],
                'steps' => ['Siapkan Service Account WeChat yang sudah terverifikasi.', 'Masukkan alamat IP server ini ke daftar putih WeChat.', 'Di Basic Configuration, tempel URL webhook dan token yang sama, lalu pilih mode Plaintext.'],
            ],
            'google_review' => [
                'label' => 'Ulasan Google', 'short' => 'Ulasan Google', 'icon' => 'star', 'color' => '#e37400', 'group' => 'Lainnya',
                'driver' => Drivers\GoogleReviews::class, 'window' => null, 'buttons' => 0, 'file' => false, 'official' => true, 'poll' => true, 'oauth' => true, 'no_bot' => true,
                'desc' => 'Ulasan Google Maps masuk ke inbox dan dibalas dari sini. Balasannya tampil publik.',
                'fields' => [['client_id', 'OAuth Client ID', 'text', true, 'Google Cloud Console > Credentials, jenis Web application.'], ['client_secret', 'OAuth Client secret', 'password', true, ''], ['location_id', 'ID lokasi', 'text', false, 'Kosongkan untuk memakai lokasi pertama di akun Anda.']],
                'steps' => ['Verifikasi Profil Bisnis di Google.', 'Ajukan akses Business Profile API untuk proyek Google Cloud Anda, lalu aktifkan API ulasan, account management, dan business information.', 'Buat OAuth client jenis Web dan tempel alamat balik yang tampil di halaman kanal ini.', 'Simpan kanal lalu tekan Hubungkan akun. Ulasan baru dicek tiap 15 menit.'],
            ],
            'tiktokshop' => [
                'label' => 'TikTok Shop & Tokopedia', 'short' => 'TikTok Shop', 'icon' => 'store', 'color' => '#ee1d52', 'group' => 'Marketplace',
                'driver' => Drivers\TikTokShop::class, 'window' => null, 'buttons' => 0, 'file' => false, 'official' => true,
                'desc' => 'Chat pembeli TikTok Shop dan Tokopedia lewat satu API layanan pelanggan.',
                'fields' => [['app_key', 'App key', 'text', true, ''], ['app_secret', 'App secret', 'password', true, ''], ['access_token', 'Access token', 'password', true, ''], ['shop_cipher', 'Shop cipher', 'text', true, ''], ['shop_id', 'Shop ID', 'text', false, '']],
                'steps' => ['Daftar di TikTok Shop Partner Center dan buat aplikasi.', 'Ajukan izin customer service lalu otorisasi toko.', 'Pasang URL webhook untuk kejadian pesan baru.'],
                'warning' => 'Butuh persetujuan TikTok Shop. Format mengikuti SDK komunitas dan belum diuji ke server asli.',
            ],
            'shopee' => [
                'label' => 'Shopee Chat', 'short' => 'Shopee', 'icon' => 'store', 'color' => '#ee4d2d', 'group' => 'Marketplace',
                'driver' => Drivers\Shopee::class, 'window' => null, 'buttons' => 0, 'file' => false, 'official' => true, 'no_bot' => true,
                'desc' => 'Chat pembeli Shopee lewat aplikasi Seller In House milik toko sendiri.',
                'fields' => [['partner_id', 'Partner ID', 'text', true, ''], ['partner_key', 'Partner key', 'password', true, ''], ['shop_id', 'Shop ID', 'text', true, ''], ['access_token', 'Access token', 'password', true, 'Berlaku 4 jam, diperbarui otomatis bila refresh token diisi.'], ['refresh_token', 'Refresh token', 'password', false, '']],
                'steps' => ['Daftar di open.shopee.com sebagai Seller In House System.', 'Minta izin SellerChat ke Account Manager toko Anda. Shopee memberi izin ini secara terbatas.', 'Pasang URL webhook dan nyalakan Webchat Push.'],
                'warning' => 'Izin chat Shopee hanya untuk toko yang disetujui, dan balasan bot dilaporkan dilarang. Bot dimatikan di kanal ini.',
            ],
            'lazada' => [
                'label' => 'Lazada Chat', 'short' => 'Lazada', 'icon' => 'store', 'color' => '#0f146d', 'group' => 'Marketplace',
                'driver' => Drivers\Lazada::class, 'window' => null, 'buttons' => 0, 'file' => false, 'official' => true, 'poll' => true,
                'desc' => 'Chat pembeli Lazada, diambil berkala dari Lazada Open Platform.',
                'fields' => [['app_key', 'App key', 'text', true, ''], ['app_secret', 'App secret', 'password', true, ''], ['access_token', 'Access token', 'password', true, '']],
                'steps' => ['Daftar di open.lazada.com sebagai aplikasi IM Chat in-house.', 'Minta seller ID di-whitelist lalu otorisasi toko.', 'Pesan diambil tiap menit lewat cron.'],
                'warning' => 'Format mengikuti dokumen komunitas dan belum diuji ke server asli.',
            ],
            'email' => [
                'label' => 'Email (IMAP/SMTP)', 'short' => 'Email', 'icon' => 'mail', 'color' => '#b45309', 'group' => 'Lainnya',
                'driver' => Drivers\Email::class, 'window' => null, 'buttons' => 0, 'file' => true, 'official' => true, 'poll' => true,
                'desc' => 'Kotak masuk email tim menjadi percakapan, lengkap dengan subjek dan lampiran.',
                'fields' => [['address', 'Alamat email', 'text', true, ''], ['from_name', 'Nama pengirim', 'text', false, ''], ['username', 'Username', 'text', false, 'Kosongkan bila sama dengan alamat email.'], ['password', 'Kata sandi / app password', 'password', true, 'Gmail: pakai App Password.'], ['imap_host', 'Server IMAP', 'text', true, 'Hostinger: imap.hostinger.com'], ['imap_port', 'Port IMAP', 'text', false, '993'], ['smtp_host', 'Server SMTP', 'text', true, 'Hostinger: smtp.hostinger.com'], ['smtp_port', 'Port SMTP', 'text', false, '465']],
                'steps' => ['Isi alamat, kata sandi, dan server email Anda.', 'Gmail: nyalakan verifikasi dua langkah lalu buat App Password.', 'Microsoft 365 dan Outlook punya kanal sendiri: Email Microsoft 365.', 'Email baru diambil tiap menit lewat cron.'],
            ],
            'microsoft365' => [
                'label' => 'Email Microsoft 365', 'short' => 'Outlook', 'icon' => 'mail', 'color' => '#0f6cbd', 'group' => 'Lainnya',
                'driver' => Drivers\Microsoft365::class, 'window' => null, 'buttons' => 0, 'file' => true, 'official' => true, 'poll' => true, 'oauth' => true,
                'desc' => 'Email Microsoft 365, Outlook.com, dan Hotmail lewat Microsoft Graph, tanpa kata sandi aplikasi.',
                'fields' => [['client_id', 'Application (client) ID', 'text', true, 'Microsoft Entra > App registrations.'], ['client_secret', 'Client secret', 'password', true, 'Certificates & secrets. Catat tanggal kedaluwarsanya.'], ['tenant', 'Tenant ID', 'text', false, 'Kosongkan untuk mengizinkan akun kantor dan pribadi.']],
                'steps' => ['Buka Microsoft Entra admin center, buat App registration jenis Web.', 'Tempel alamat balik (redirect URI) yang tampil di halaman kanal ini.', 'Tambahkan izin Microsoft Graph delegated: Mail.ReadWrite, Mail.Send, User.Read, dan offline_access.', 'Simpan kanal, lalu tekan Hubungkan akun dan masuk dengan kotak surat tim.', 'Email baru diambil tiap menit lewat cron.'],
            ],
            'twilio' => [
                'label' => 'SMS via Twilio', 'short' => 'SMS', 'icon' => 'message-square-text', 'color' => '#be123c', 'group' => 'Lainnya',
                'driver' => Drivers\Twilio::class, 'window' => null, 'buttons' => 0, 'file' => false, 'official' => true,
                'desc' => 'SMS dua arah di negara yang mendukung. Di Indonesia SMS Twilio hanya bisa keluar.',
                'fields' => [['account_sid', 'Account SID', 'text', true, ''], ['auth_token', 'Auth token', 'password', true, ''], ['from', 'Nomor / Sender ID / Messaging Service SID', 'text', true, '']],
                'steps' => ['Buat akun Twilio dan beli nomor atau daftarkan sender ID.', 'Untuk Indonesia, sender ID harus didaftarkan dulu (sekitar 3 sampai 4 minggu).', 'Pasang URL webhook di nomor atau Messaging Service.'],
            ],
            'zenziva' => [
                'label' => 'SMS via Zenziva', 'short' => 'SMS Zenziva', 'icon' => 'message-square-text', 'color' => '#9f1239', 'group' => 'Lainnya',
                'driver' => Drivers\Zenziva::class, 'window' => null, 'buttons' => 0, 'file' => false, 'official' => true, 'outbound_only' => true,
                'desc' => 'SMS notifikasi dan OTP Indonesia. Hanya pesan keluar.',
                'fields' => [['userkey', 'Userkey', 'text', true, ''], ['passkey', 'Passkey', 'password', true, ''], ['base_url', 'Alamat API', 'text', false, 'https://console.zenziva.net/reguler/api/sendsms/']],
                'steps' => ['Daftar di zenziva.id dan isi saldo.', 'Salin userkey dan passkey dari dasbor.'],
                'warning' => 'Format mengikuti paket komunitas lama. Cocokkan alamat API dengan dasbor Anda.',
            ],
            'webchat' => [
                'label' => 'Live chat website', 'short' => 'Live chat', 'icon' => 'messages-square', 'color' => '#0b6b53', 'group' => 'Chat',
                'driver' => Drivers\WebChat::class, 'window' => null, 'buttons' => 20, 'file' => true, 'read' => true, 'official' => true, 'builtin' => true,
                'desc' => 'Widget chat untuk website Anda. Langsung aktif tanpa mendaftar ke pihak lain.',
                'fields' => [],
                'steps' => ['Simpan kanal, salin kode widget, lalu tempel sebelum penutup body di website Anda.'],
            ],
            'custom' => [
                'label' => 'Kanal kustom (API)', 'short' => 'Kustom', 'icon' => 'plug', 'color' => '#475569', 'group' => 'Lainnya',
                'driver' => Drivers\Custom::class, 'window' => null, 'buttons' => 20, 'file' => true, 'read' => true, 'official' => true,
                'desc' => 'Hubungkan aplikasi Anda sendiri lewat webhook dua arah bertanda tangan.',
                'fields' => [['outbound_url', 'URL penerima pesan keluar', 'text', true, 'Aplikasi Anda menerima pesan agen di alamat ini.'], ['secret', 'Kunci tanda tangan', 'password', true, 'Dipakai untuk HMAC SHA-256 di kedua arah.']],
                'steps' => ['Siapkan endpoint di aplikasi Anda untuk menerima pesan keluar.', 'Kirim pesan masuk ke URL webhook di bawah dengan header X-Signature.', 'Format lengkap ada di menu Integrasi > Dokumentasi API.'],
            ],
        ];
    }

    public static function get(string $type): array
    {
        return self::all()[$type] ?? ['label' => $type, 'short' => $type, 'icon' => 'message-circle', 'color' => '#475569', 'fields' => [], 'steps' => [], 'driver' => Drivers\Custom::class, 'window' => null, 'buttons' => 0];
    }

    public static function driver(Channel $channel): Drivers\Driver
    {
        if ($channel->is_demo && $channel->type !== 'webchat') {
            return new Drivers\Demo($channel);
        }
        $class = self::get($channel->type)['driver'];

        return new $class($channel);
    }

    /** Driver asli walau kanal masih demo (dipakai untuk uji koneksi). */
    public static function realDriver(Channel $channel): Drivers\Driver
    {
        $class = self::get($channel->type)['driver'];

        return new $class($channel);
    }
}
