<?php

namespace App\Support;

use App\Services\Orders;

/** Isi halaman pengaturan. Kolom: [kunci, label, jenis, aturan, pilihan tambahan]. Kunci berawalan "secret:" disimpan terenkripsi. */
class SettingSections
{
    /** @return array<string,array{title:string,icon:string,sub:string,fields?:array,view?:string}> */
    public static function all(): array
    {
        $area = 'nullable|string|max:5000';
        $on = 'boolean';

        return [
            'bisnis' => ['title' => 'Profil bisnis', 'icon' => 'store', 'sub' => 'Nama, logo, warna, dan zona waktu', 'fields' => [
                ['ws:name', 'Nama bisnis', 'text', 'required|string|max:120'], ['ws:slug', 'Alamat halaman publik', 'text', 'required|alpha_dash:ascii|max:60', ['hint' => 'Dipakai di tautan toko, booking, dan pusat bantuan. Tautan lama berhenti bila diubah.']],
                ['ws:color', 'Warna utama', 'color', 'required|regex:/^#[0-9a-fA-F]{6}$/'], ['ws:timezone', 'Zona waktu', 'select', 'required|timezone', ['options' => ['Asia/Jakarta' => 'WIB (Jakarta)', 'Asia/Makassar' => 'WITA (Makassar)', 'Asia/Jayapura' => 'WIT (Jayapura)', 'Asia/Singapore' => 'Singapura', 'Asia/Kuala_Lumpur' => 'Kuala Lumpur']]],
                ['ws:logo', 'Logo', 'file', 'nullable|image|max:2048'],
            ]],
            'jam' => ['title' => 'Jam kerja', 'icon' => 'clock', 'sub' => 'Dipakai SLA, booking, dan pesan otomatis', 'view' => 'jam', 'fields' => [['holidays', 'Hari libur', 'textarea', $area, ['hint' => 'Satu tanggal per baris, format 2027-01-01']]]],
            'inbox' => ['title' => 'Inbox dan pesan otomatis', 'icon' => 'inbox', 'sub' => 'Sambutan, pesan di luar jam, dan penutupan chat', 'fields' => [
                ['inbox.welcome', 'Sambutan chat baru', 'textarea', $area, ['hint' => 'Dikirim sekali saat pelanggan baru menyapa di jam kerja. Kosongkan bila tidak perlu.']], ['inbox.away', 'Pesan di luar jam kerja', 'textarea', $area],
                ['inbox.reopen_hours', 'Chat selesai dibuka lagi bila dibalas dalam (jam)', 'number', 'required|integer|between:0,720', ['default' => 48, 'hint' => 'Lewat dari ini, balasan pelanggan menjadi percakapan baru.']],
                ['inbox.auto_close_hours', 'Tutup otomatis bila pelanggan diam (jam)', 'number', 'required|integer|between:0,720', ['default' => 0, 'hint' => 'Isi 0 untuk tidak menutup otomatis.']],
                ['inbox.unanswered_minutes', 'Anggap terlalu lama menunggu setelah (menit)', 'number', 'required|integer|between:1,1440', ['default' => 30]],
                ['inbox.capture_phone', 'Simpan otomatis nomor HP dan email yang ditulis pelanggan', 'check', $on, ['default' => true]], ['inbox.ask_category', 'Wajib pilih kategori saat menutup chat', 'check', $on],
                ['inbox.close_categories', 'Kategori penutupan', 'textarea', $area, ['default' => "Pertanyaan produk\nPesanan\nKeluhan\nPengembalian\nLainnya", 'hint' => 'Satu per baris']],
            ]],
            'routing' => ['title' => 'Pembagian chat', 'icon' => 'shuffle', 'sub' => 'Siapa yang menerima chat baru', 'fields' => [
                ['routing.strategy', 'Cara membagi', 'select', 'required|in:manual,round_robin,least_busy', ['default' => 'manual', 'options' => ['manual' => 'Diambil sendiri oleh petugas', 'round_robin' => 'Bergiliran', 'least_busy' => 'Ke petugas dengan chat paling sedikit']]],
                ['routing.sticky', 'Utamakan petugas yang pernah menangani pelanggan itu', 'check', $on, ['default' => true]],
            ]],
            'sales' => ['title' => 'Penjualan', 'icon' => 'handshake', 'sub' => 'Alasan kalah, batas diskon, dan syarat penawaran', 'fields' => [
                ['sales.lost_reasons', 'Alasan deal kalah', 'textarea', $area, ['default' => "Harga terlalu tinggi\nPilih pesaing\nTidak ada kabar\nBelum butuh\nStok kosong", 'hint' => 'Satu per baris']], ['sales.quote_discount_limit', 'Diskon penawaran tanpa persetujuan, paling banyak (persen)', 'number', 'required|numeric|between:0,100', ['default' => 10]], ['sales.quote_terms', 'Syarat bawaan penawaran', 'textarea', $area],
                ['sales.visit_radius', 'Jarak wajar check-in dari titik pelanggan (meter)', 'number', 'required|integer|between:0,20000', ['default' => 200, 'hint' => 'Check-in di luar jarak ini ditandai. Isi 0 untuk mematikan.']], ['sales.visit_strict', 'Tolak check-in di luar jarak itu', 'check', $on],
                ['sales.commission_rate', 'Komisi bawaan dari deal menang (persen)', 'number', 'nullable|numeric|between:0,100', ['default' => 0, 'hint' => 'Dipakai bila orang itu tidak punya persentase sendiri di Target penjualan.']],
                ['sales.repeat', 'Buat tugas otomatis saat pelanggan waktunya belanja lagi', 'check', $on],
            ]],
            'tickets' => ['title' => 'Tiket', 'icon' => 'ticket', 'sub' => 'Kategori keluhan', 'fields' => [['tickets.categories', 'Kategori tiket', 'textarea', $area, ['default' => "Keluhan\nPertanyaan\nPengembalian\nTeknis\nPembayaran", 'hint' => 'Satu per baris']]]],
            'store' => ['title' => 'Toko dan pembayaran', 'icon' => 'shopping-bag', 'sub' => 'Rekening, Midtrans, Xendit, ongkir, dan pemberitahuan', 'fields' => [
                ['store.on', 'Toko online dibuka', 'check', $on, ['default' => true]], ['store.tax_rate', 'Pajak (persen)', 'number', 'required|numeric|between:0,100', ['default' => 0]],
                ['store.bank_accounts', 'Rekening untuk transfer manual', 'textarea', $area, ['hint' => 'Satu rekening per baris. Pelanggan mengunggah bukti, lalu petugas mencocokkannya.']],
                ['secret:midtrans.server_key', 'Midtrans server key', 'secret', 'nullable|string|max:300', ['hint' => 'Alamat notifikasi: '.url('/bayar/notifikasi/midtrans')]], ['payment.midtrans_production', 'Midtrans mode produksi', 'check', $on, ['hint' => 'Matikan selama masih memakai kunci sandbox.']],
                ['secret:xendit.secret_key', 'Xendit secret key', 'secret', 'nullable|string|max:300'], ['secret:xendit.callback_token', 'Xendit webhook verification token', 'secret', 'nullable|string|max:300', ['hint' => 'Alamat webhook: '.url('/bayar/notifikasi/xendit')]],
                ['payment.autocharge', 'Debit kartu otomatis untuk langganan', 'check', $on, ['hint' => 'Nyalakan setelah Midtrans atau Xendit menyetujui transaksi berulang di akun Anda. Pelanggan tetap harus mencentang persetujuan sendiri.']],
                ['secret:rajaongkir.key', 'RajaOngkir (Komerce) API key', 'secret', 'nullable|string|max:300'], ['store.origin_id', 'ID kota asal di RajaOngkir', 'text', 'nullable|string|max:20'], ['store.couriers', 'Kurir', 'text', 'nullable|string|max:200', ['default' => 'jne:jnt:sicepat', 'hint' => 'Pisahkan dengan titik dua']], ['store.flat_shipping', 'Ongkir rata bila RajaOngkir tidak dipakai', 'number', 'required|integer|min:0', ['default' => 0]],
                ['store.notify', 'Kabari pelanggan saat status pesanan berubah', 'check', $on, ['default' => true]],
                ['store.remind_hours', 'Ingatkan tagihan yang belum dibayar setelah (jam)', 'number', 'required|integer|between:0,72', ['default' => 0, 'hint' => 'Dikirim sekali di chat asalnya, di luar jam tenang. Isi 0 untuk mematikan.']], ['store.cancel_hours', 'Batalkan pesanan yang belum dibayar setelah (jam)', 'number', 'required|integer|between:0,720', ['default' => 0, 'hint' => 'Stoknya dikembalikan. Isi 0 untuk mematikan.']],
                ...collect(['reminder' => 'Tagihan belum dibayar', 'paid' => 'Lunas', 'shipped' => 'Dikirim', 'completed' => 'Selesai', 'cancelled' => 'Dibatalkan'])->map(fn ($l, $k) => ['store.notice_'.$k, $k === 'reminder' ? 'Kabar tagihan belum dibayar' : 'Kabar saat '.mb_strtolower($l), 'textarea', $area, ['default' => Orders::NOTICES[$k]]])->values()->all(),
            ]],
            'community' => ['title' => 'Komunitas', 'icon' => 'users-round', 'sub' => 'Forum tanya jawab antar pelanggan', 'fields' => [['community.on', 'Buka forum untuk umum', 'check', $on], ['community.moderate', 'Periksa tulisan pengunjung sebelum tampil', 'check', $on, ['default' => true]], ['community.categories', 'Kategori', 'textarea', $area, ['default' => "Tanya jawab\nTips\nSaran", 'hint' => 'Satu per baris']], ['community.rules', 'Aturan forum', 'textarea', $area]]],
            'booking' => ['title' => 'Booking', 'icon' => 'calendar-check', 'sub' => 'Pengingat jadwal', 'fields' => [['booking.remind_hours', 'Kirim pengingat sebelum jadwal (jam)', 'number', 'required|integer|between:1,168', ['default' => 24]]]],
            'campaign' => ['title' => 'Broadcast', 'icon' => 'megaphone', 'sub' => 'Jam tenang, kata berhenti, dan tarif', 'fields' => [
                ['campaign.respect_quiet', 'Tahan broadcast di jam tenang', 'check', $on, ['default' => true]], ['campaign.quiet_from', 'Jam tenang mulai', 'time', 'required|date_format:H:i', ['default' => '21:00']], ['campaign.quiet_to', 'Jam tenang selesai', 'time', 'required|date_format:H:i', ['default' => '08:00']],
                ['campaign.stop_words', 'Kata untuk berhenti berlangganan', 'text', 'required|string|max:200', ['default' => 'STOP,BERHENTI,UNSUBSCRIBE']], ['campaign.stop_reply', 'Balasan setelah berhenti', 'textarea', $area, ['default' => 'Baik, Anda tidak akan menerima pesan promosi lagi. Ketik MULAI bila ingin berlangganan kembali.']],
                ['cost.wa_marketing', 'Tarif WhatsApp promosi per pesan (rupiah)', 'number', 'nullable|numeric|min:0', ['hint' => 'Salin dari daftar tarif Meta terbaru. Hanya untuk perkiraan.']], ['cost.wa_utility', 'Tarif WhatsApp pemberitahuan per pesan', 'number', 'nullable|numeric|min:0'], ['cost.wa_authentication', 'Tarif WhatsApp kode masuk per pesan', 'number', 'nullable|numeric|min:0'], ['cost.sms', 'Tarif SMS per pesan', 'number', 'nullable|numeric|min:0'],
            ]],
            'ai' => ['title' => 'Serah terima AI', 'icon' => 'bot', 'sub' => 'Kalimat saat AI menyerahkan ke manusia', 'fields' => [['ai.handoff_text', 'Kalimat serah terima', 'textarea', $area, ['default' => 'Baik, saya sambungkan ke tim kami ya. Mohon tunggu sebentar.', 'hint' => 'Kunci dan model AI diatur di menu Agen AI.']]]],
            'ads' => ['title' => 'Iklan Meta', 'icon' => 'target', 'sub' => 'Kirim hasil penjualan ke Conversions API', 'fields' => [['ads.dataset_id', 'Dataset ID', 'text', 'nullable|string|max:60', ['hint' => 'Meta Events Manager. Pembelian dari iklan klik ke WhatsApp dikirim balik supaya iklannya belajar.']], ['secret:ads.token', 'Access token Conversions API', 'secret', 'nullable|string|max:500']]],
            'voice' => ['title' => 'Telepon', 'icon' => 'phone', 'sub' => 'Akun Twilio, suara, dan aturan call center', 'fields' => [
                ['secret:voice.sid', 'Account SID', 'secret', 'nullable|string|max:100'], ['secret:voice.token', 'Auth token', 'secret', 'nullable|string|max:200'],
                ['voice.from', 'Nomor pemanggil', 'text', 'nullable|string|max:60', ['hint' => 'Nomor Twilio dengan kode negara, misalnya +62 atau +1']],
                ['secret:voice.key_sid', 'API key SID', 'secret', 'nullable|string|max:100', ['hint' => 'Untuk menelepon langsung di browser. Buat di Twilio, menu API keys.']], ['secret:voice.key_secret', 'API key secret', 'secret', 'nullable|string|max:200'],
                ['voice.sip_out', 'Trunk SIP untuk telepon keluar', 'text', 'nullable|string|max:150', ['hint' => 'Kosongkan bila memakai nomor Twilio. Bila punya trunk SIP sendiri, isi seperti {nomor}@sip.penyedia.co.id']],
                ['voice.record', 'Rekam telepon', 'check', $on, ['hint' => 'Penelepon diberi tahu lebih dulu dengan kalimat di bawah.']],
                ['voice.record_notice', 'Kalimat pemberitahuan rekaman', 'text', 'nullable|string|max:300', ['default' => 'Percakapan ini direkam untuk menjaga mutu layanan.']],
                ['voice.voicemail_text', 'Sapaan pesan suara', 'textarea', $area, ['default' => 'Maaf, petugas kami belum bisa menerima telepon Anda. Tinggalkan pesan setelah nada, lalu tutup telepon.']],
                ['voice.missed_text', 'Chat otomatis setelah telepon tidak terjawab', 'textarea', $area, ['hint' => 'Dikirim ke percakapan terakhir selama masih boleh dibalas gratis. Kosongkan untuk mematikan.']],
                ['voice.ai_greeting', 'Sapaan AI di telepon', 'text', 'nullable|string|max:300', ['hint' => 'AI wajib menyebut dirinya AI. Kosongkan untuk memakai sapaan bawaan.']],
                ['voice.wrap_seconds', 'Jeda setelah telepon (detik)', 'number', 'nullable|integer|min:0|max:600', ['default' => 15, 'hint' => 'Waktu petugas menulis catatan sebelum berdering lagi']],
                ['voice.tts', 'Suara pembaca', 'text', 'nullable|string|max:60', ['default' => 'Google.id-ID-Standard-A', 'hint' => 'Nama suara Bahasa Indonesia di Twilio']],
            ]],
            'sso' => ['title' => 'Masuk dengan SSO', 'icon' => 'key-round', 'sub' => 'Google Workspace, Microsoft Entra, Okta, dan penyedia OpenID Connect atau SAML lain', 'fields' => [
                ['sso.on', 'Nyalakan SSO', 'check', $on, ['hint' => 'Alamat masuk tim Anda: '.(app()->runningInConsole() || ! Tenant::get() ? '-' : route('sso.start', Tenant::get()->slug)).']],
                ['sso.type', 'Jenis', 'select', 'nullable|in:oidc,saml', ['default' => 'oidc', 'options' => ['oidc' => 'OpenID Connect', 'saml' => 'SAML 2.0']]],
                ['sso.issuer', 'Alamat penerbit (issuer)', 'url', 'nullable|url|max:300', ['hint' => 'OpenID Connect. Google: https://accounts.google.com. Microsoft: https://login.microsoftonline.com/ID-TENANT/v2.0. Alamat balik (redirect URI) di penyedia: '.url('/masuk/sso/balik'), 'when' => 'sso.type:oidc']], ['sso.client_id', 'Client ID', 'text', 'nullable|string|max:300', ['when' => 'sso.type:oidc']], ['secret:sso.client_secret', 'Client secret', 'secret', 'nullable|string|max:500', ['when' => 'sso.type:oidc']],
                ['sso.saml_metadata', 'Metadata XML dari penyedia', 'textarea', 'nullable|string|max:60000', ['when' => 'sso.type:saml', 'hint' => 'Tempel isi berkas metadata, atau isi tiga kolom di bawah. Di penyedia, isi entity ID dan alamat ACS dari '.(app()->runningInConsole() || ! Tenant::get() ? '-' : route('sso.meta', Tenant::get()->slug).' dan '.route('sso.acs', Tenant::get()->slug)).'. NameID memakai email.']],
                ['sso.saml_entity', 'Entity ID penyedia', 'text', 'nullable|string|max:300', ['when' => 'sso.type:saml']], ['sso.saml_url', 'Alamat masuk (SSO URL)', 'url', 'nullable|url|max:500', ['when' => 'sso.type:saml']],
                ['sso.saml_cert', 'Sertifikat X.509', 'textarea', 'nullable|string|max:8000', ['when' => 'sso.type:saml']],
                ['sso.domains', 'Domain email yang boleh masuk', 'text', 'nullable|string|max:500', ['hint' => 'Pisahkan dengan koma, misalnya perusahaan.co.id']],
                ['sso.auto', 'Buat akun otomatis untuk orang baru dari domain itu', 'check', $on, ['hint' => 'Hanya jalan bila domain di atas diisi.']], ['sso.role', 'Peran untuk akun baru', 'select', 'nullable|in:agent,sales,viewer', ['default' => 'agent', 'options' => ['agent' => 'Agen CS', 'sales' => 'Sales', 'viewer' => 'Hanya lihat']]],
                ['sso.only', 'Wajibkan SSO, kecuali pemilik', 'check', $on, ['hint' => 'Coba masuk lewat SSO dulu sebelum menyalakan ini.']],
            ]],
            'keamanan' => ['title' => 'Keamanan', 'icon' => 'shield-check', 'sub' => 'Kode dua langkah dan batas alamat IP', 'fields' => [['security.require_2fa', 'Wajibkan kode dua langkah untuk semua anggota', 'check', $on], ['security.ip_allow', 'Hanya boleh dibuka dari alamat IP ini', 'textarea', $area, ['hint' => 'Satu alamat per baris. Kosongkan untuk mengizinkan semua. Alamat Anda sekarang: '.(app()->runningInConsole() ? '-' : request()->ip())]]]],
        ];
    }
}
