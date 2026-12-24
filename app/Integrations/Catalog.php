<?php

namespace App\Integrations;

/**
 * Toko aplikasi. Kolom: [kunci, label, jenis, wajib, petunjuk]. Jenis secret disimpan terenkripsi.
 * Menambah aplikasi: daftarkan di sini, lalu tulis caranya mengirim di Sender (kejadian) atau Shops (toko).
 */
class Catalog
{
    // @icons(bell-ring, chart-column, contact, hash, mail, mail-check, message-circle, message-square, notebook-text, send, sheet, shopping-bag, shopping-cart, square-kanban, table-2, users, workflow)
    private const ORDER = ['order.created', 'order.paid'];

    private const TEAM = ['ticket.created', 'order.paid', 'deal.won', 'form.submitted', 'sla.breached'];

    /** @return array<string,array{name:string,group:string,icon:string,sub:string,kind:string,fields:array,events:list<string>,steps:list<string>,note?:string}> */
    public static function all(): array
    {
        $hook = fn (string $n, string $icon, string $ph, array $steps) => ['name' => $n, 'group' => 'Pemberitahuan tim', 'icon' => $icon, 'sub' => 'Kabari tim di '.$n.' saat ada tiket, pesanan, atau deal.', 'kind' => 'event', 'fields' => [['url', 'Alamat webhook', 'secret', true, $ph]], 'events' => self::TEAM, 'steps' => $steps];
        $auto = fn (string $n, string $s) => ['name' => $n, 'group' => 'Otomasi', 'icon' => 'workflow', 'sub' => 'Teruskan kejadian ke '.$n.' dan sambungkan ke ribuan aplikasi lain.', 'kind' => 'event', 'fields' => [['url', 'Alamat webhook', 'secret', true, $s]], 'events' => self::ORDER, 'steps' => ['Buat alur baru di '.$n.' dengan pemicu Webhook.', 'Tempel alamat webhook-nya di sini, lalu tekan Kirim percobaan.', 'Untuk arah sebaliknya, pakai API atau webhook masuk di Pengaturan, Integrasi dan API.']];
        $contact = ['contact.created', 'form.submitted'];

        return [
            'slack' => $hook('Slack', 'hash', 'https://hooks.slack.com/services/...', ['Di Slack, buat aplikasi lalu nyalakan Incoming Webhooks.', 'Pilih kanalnya dan salin alamat webhook.']),
            'discord' => $hook('Discord', 'message-square', 'https://discord.com/api/webhooks/...', ['Buka pengaturan kanal Discord, Integrations, Webhooks.', 'Buat webhook dan salin alamatnya.']),
            'teams' => $hook('Microsoft Teams', 'users', 'https://...logic.azure.com/...', ['Di kanal Teams, buka Workflows.', 'Pilih "Post to a channel when a webhook request is received", lalu salin alamatnya.']),
            'google_chat' => $hook('Google Chat', 'message-circle', 'https://chat.googleapis.com/v1/spaces/...', ['Buka ruang di Google Chat, menu Apps & integrations.', 'Tambah webhook dan salin alamatnya.']),
            'telegram_notify' => ['name' => 'Telegram untuk tim', 'group' => 'Pemberitahuan tim', 'icon' => 'send', 'sub' => 'Kirim kabar ke grup Telegram tim Anda.', 'kind' => 'event', 'fields' => [['token', 'Token bot', 'secret', true, 'Dari @BotFather'], ['chat_id', 'ID grup', 'text', true, 'Diawali tanda minus, misalnya -1001234567890']], 'events' => self::TEAM, 'steps' => ['Buat bot lewat @BotFather, lalu masukkan ke grup tim.', 'Isi token bot dan ID grupnya.']],
            'ntfy' => ['name' => 'ntfy', 'group' => 'Pemberitahuan tim', 'icon' => 'bell-ring', 'sub' => 'Notifikasi ponsel gratis tanpa akun.', 'kind' => 'event', 'fields' => [['url', 'Alamat topik', 'secret', true, 'https://ntfy.sh/nama-topik-yang-sulit-ditebak']], 'events' => self::TEAM, 'steps' => ['Pasang aplikasi ntfy di ponsel dan ikuti satu topik.', 'Isi alamat topik yang sama di sini. Siapa pun yang tahu namanya bisa membaca, jadi pakai nama yang sulit ditebak.']],

            'google_sheets' => ['name' => 'Google Sheets', 'group' => 'Data dan catatan', 'icon' => 'sheet', 'sub' => 'Tambah satu baris di spreadsheet setiap ada pesanan, lead, atau deal.', 'kind' => 'event', 'fields' => [['url', 'Alamat web app Apps Script', 'secret', true, 'https://script.google.com/macros/s/.../exec']], 'events' => ['order.paid', 'form.submitted', 'deal.won'],
                'steps' => ['Buka spreadsheet, menu Ekstensi, Apps Script.', 'Tempel kode yang tampil di bawah, lalu Terapkan sebagai Aplikasi web dengan akses "Siapa saja".', 'Salin alamat yang berakhiran /exec ke sini.'], 'code' => "function doPost(e) {\n  const d = JSON.parse(e.postData.contents);\n  const s = SpreadsheetApp.getActiveSpreadsheet();\n  const sheet = s.getSheetByName(d.sheet) || s.insertSheet(d.sheet);\n  if (sheet.getLastRow() === 0) sheet.appendRow(d.header);\n  sheet.appendRow(d.row);\n  return ContentService.createTextOutput('ok');\n}"],
            'airtable' => ['name' => 'Airtable', 'group' => 'Data dan catatan', 'icon' => 'table-2', 'sub' => 'Simpan lead dan pesanan sebagai baris Airtable.', 'kind' => 'event', 'fields' => [['token', 'Personal access token', 'secret', true, 'Izin data.records:write'], ['base', 'Base ID', 'text', true, 'Diawali app'], ['table', 'Nama tabel', 'text', true, 'Kolomnya: Kejadian, Nama, Telepon, Email, Nilai, Keterangan, Waktu']], 'events' => ['order.paid', 'form.submitted'], 'steps' => ['Buat tabel dengan kolom teks: Kejadian, Nama, Telepon, Email, Nilai, Keterangan, Waktu.', 'Buat personal access token untuk base itu.']],
            'notion' => ['name' => 'Notion', 'group' => 'Data dan catatan', 'icon' => 'notebook-text', 'sub' => 'Buat halaman di database Notion untuk tiap kejadian.', 'kind' => 'event', 'fields' => [['token', 'Integration secret', 'secret', true, 'Diawali ntn_ atau secret_'], ['database', 'Database ID', 'text', true, '32 huruf dan angka di alamat database']], 'events' => ['ticket.created', 'form.submitted'], 'steps' => ['Buat integrasi internal di Notion dan salin secret-nya.', 'Di database tujuan, menu Connections, sambungkan integrasi itu.', 'Judul halaman memakai kolom judul bawaan. Rinciannya ditulis di isi halaman.']],
            'trello' => ['name' => 'Trello', 'group' => 'Data dan catatan', 'icon' => 'square-kanban', 'sub' => 'Buat kartu Trello dari tiket atau deal baru.', 'kind' => 'event', 'fields' => [['key', 'API key', 'secret', true, ''], ['token', 'Token', 'secret', true, ''], ['list', 'ID daftar', 'text', true, 'Buka kartu, tambah .json di alamatnya, lalu cari idList']], 'events' => ['ticket.created'], 'steps' => ['Buat Power-Up di trello.com/power-ups/admin untuk mendapat API key dan token.', 'Isi ID daftar tujuan.']],

            'mailchimp' => ['name' => 'Mailchimp', 'group' => 'Pemasaran', 'icon' => 'mail', 'sub' => 'Masukkan kontak baru yang punya email ke audience Mailchimp.', 'kind' => 'event', 'fields' => [['key', 'API key', 'secret', true, 'Berakhiran -us21 atau sejenisnya'], ['list', 'Audience ID', 'text', true, '']], 'events' => $contact, 'steps' => ['Buat API key di Account, Extras, API keys.', 'Kontak masuk dengan status "pending", jadi Mailchimp meminta persetujuan orangnya dulu lewat email.']],
            'brevo' => ['name' => 'Brevo', 'group' => 'Pemasaran', 'icon' => 'mail-check', 'sub' => 'Salin kontak baru ke daftar Brevo.', 'kind' => 'event', 'fields' => [['key', 'API key', 'secret', true, 'Diawali xkeysib-'], ['list', 'ID daftar', 'text', true, 'Angka']], 'events' => $contact, 'steps' => ['Buat API key di SMTP & API.', 'Isi nomor daftar tujuan.']],
            'hubspot' => ['name' => 'HubSpot', 'group' => 'Pemasaran', 'icon' => 'contact', 'sub' => 'Salin kontak baru ke HubSpot.', 'kind' => 'event', 'fields' => [['token', 'Token private app', 'secret', true, 'Diawali pat-']], 'events' => $contact, 'steps' => ['Buat private app di HubSpot dengan izin crm.objects.contacts.write.']],
            'ga4' => ['name' => 'Google Analytics 4', 'group' => 'Pemasaran', 'icon' => 'chart-column', 'sub' => 'Catat pesanan lunas sebagai purchase di Google Analytics.', 'kind' => 'event', 'fields' => [['measurement_id', 'Measurement ID', 'text', true, 'Diawali G-'], ['secret', 'API secret', 'secret', true, '']], 'events' => ['order.paid'], 'steps' => ['Di GA4, buka Data streams, pilih web, lalu Measurement Protocol API secrets.', 'Yang dikirim hanya nomor pesanan, nilai, dan nama barang. Data pribadi pelanggan tidak ikut.']],

            'woocommerce' => ['name' => 'WooCommerce', 'group' => 'Toko', 'icon' => 'shopping-cart', 'sub' => 'Tarik produk dan pesanan, lalu kirim balik stok.', 'kind' => 'shop', 'fields' => [['url', 'Alamat toko', 'url', true, 'https://tokoanda.com'], ['key', 'Consumer key', 'secret', true, 'Diawali ck_'], ['secret', 'Consumer secret', 'secret', true, 'Diawali cs_']], 'events' => [], 'steps' => ['Di WordPress, buka WooCommerce, Settings, Advanced, REST API.', 'Buat kunci dengan izin Read/Write.', 'Produk dicocokkan lewat SKU.']],
            'shopify' => ['name' => 'Shopify', 'group' => 'Toko', 'icon' => 'shopping-bag', 'sub' => 'Tarik produk dan pesanan, lalu kirim balik stok.', 'kind' => 'shop', 'fields' => [['shop', 'Nama toko', 'text', true, 'nama-toko.myshopify.com'], ['token', 'Admin API access token', 'secret', true, 'Diawali shpat_']], 'events' => [], 'steps' => ['Di admin Shopify, buka Settings, Apps, Develop apps, lalu buat aplikasi.', 'Beri izin read_products, read_orders, read_inventory, write_inventory, read_locations.', 'Produk dicocokkan lewat SKU.']],

            'zapier' => $auto('Zapier', 'https://hooks.zapier.com/hooks/catch/...'), 'make' => $auto('Make', 'https://hook.eu1.make.com/...'), 'n8n' => $auto('n8n', 'https://n8n.anda.com/webhook/...'), 'pabbly' => $auto('Pabbly Connect', 'https://connect.pabbly.com/workflow/sendwebhookdata/...'),
        ];
    }

    public static function get(string $k): ?array
    {
        return self::all()[$k] ?? null;
    }
}
