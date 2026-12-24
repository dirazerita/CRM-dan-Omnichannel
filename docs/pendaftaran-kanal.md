# Pendaftaran kanal

Semua kunci di halaman ini harus dibuat dengan akun bisnis Anda sendiri. Isi kuncinya di aplikasi, menu **Pengaturan > Kanal chat**. Jangan pernah menyimpannya di repo ini. Di basis data, kunci disimpan terenkripsi.

Selama kunci belum ada, setiap kanal bisa ditambahkan dalam **mode demo**. Mode demo tidak mengirim apa pun ke luar dan selalu diberi tanda "Demo" atau "Simulasi".

## Status uji tiap kanal

| Kanal | Sumber bentuk pesannya | Uji dengan server tiruan | Uji dengan akun sungguhan |
|---|---|---|---|
| Live chat website | Buatan sendiri | Ya, juga dicoba di peramban | Ya, kanal ini memang berjalan sendiri |
| WhatsApp Cloud API | Dokumentasi resmi Meta | Ya: terima, kirim, tombol, template, status baca | Belum |
| Instagram, Messenger | Dokumentasi resmi Meta | Ya: terima, kirim, komentar | Belum |
| Telegram, LINE | Dokumentasi resmi | Ya: terima, kirim | Belum |
| SMS Twilio | Dokumentasi resmi | Ya: terima, kirim | Belum |
| Fonnte | Dokumentasi resmi | Ya: terima, kirim | Belum |
| Wablas | Dokumentasi resmi untuk kirim; bentuk webhook masuk belum pasti | Ya: terima, kirim | Belum |
| Kanal kustom | Buatan sendiri | Ya | Belum |
| Viber | Dokumentasi resmi | Ya: terima, kirim | Belum |
| TikTok, TikTok Shop dan Tokopedia, Shopee, Lazada | Pustaka sumber terbuka, karena dokumentasi resminya tidak bisa dibaca | Ya: terima, kirim, memakai bentuk pesan dari pustaka itu | Belum, dan paling mungkin perlu disesuaikan |
| Email (IMAP dan SMTP) | Standar umum | Ya: baca isi email dan kirim lewat SMTP. Masuk ke kotak IMAP belum | Belum |
| Zenziva | Sumber lama, belum pasti | Ya: kirim | Belum |

Yang disarankan untuk mulai: **Live chat**, lalu **Telegram** (paling cepat, sekitar lima menit), lalu **WhatsApp Cloud API**.

Catatan penting:

- Webhook hanya berjalan bila aplikasi sudah dipasang di alamat `https://` yang bisa dibuka dari internet.
- Fonnte dan Wablas memakai WhatsApp Web, bukan jalur resmi. Nomor Anda bisa diblokir WhatsApp.
- Sejak 1 Oktober 2026, Meta juga menagih balasan biasa setelah 1.000 pesan per nomor per bulan. Cek tarif terbaru di Meta.

## Langkah tiap kanal

### WhatsApp Cloud API

WhatsApp Business resmi dari Meta: pesan, tombol, daftar, template, katalog, dan iklan klik ke WhatsApp.

Yang diisi di aplikasi: Phone number ID, WhatsApp Business Account ID, Access token permanen, App secret, Catalog ID (opsional).

1. Buat Meta Business Portfolio dan aplikasi di developers.facebook.com dengan kasus penggunaan WhatsApp.
2. Tambahkan nomor yang belum aktif di WhatsApp biasa, lalu verifikasi OTP.
3. Buat System User dan token permanen dengan dua izin WhatsApp.
4. Isi metode pembayaran di Meta. Sejak 1 Oktober 2026 balasan biasa juga ditagih setelah 1.000 pesan per nomor per bulan.
5. Pasang URL webhook dan verify token di bawah, lalu langganan field messages dan message_template_status_update.
6. Verifikasi bisnis agar batas kirim naik dari 250 ke 2.000 pelanggan per hari.

### WhatsApp via Fonnte

Gateway WhatsApp tidak resmi (scan QR). Murah dan cepat, tetapi nomor bisa diblokir WhatsApp.

Yang diisi di aplikasi: Token device.

1. Daftar di fonnte.com, tambahkan device, lalu scan QR dari WhatsApp.
2. Salin token device ke sini.
3. Tempel URL webhook di pengaturan device dan nyalakan autoread.

### WhatsApp via Wablas

Gateway WhatsApp tidak resmi (scan QR) dengan server per pelanggan.

Yang diisi di aplikasi: Alamat server, Token, Secret key.

1. Daftar di wablas.com, pilih server, tambah device, lalu scan QR.
2. Salin alamat server, token, dan secret key.
3. Tempel URL webhook di pengaturan device.

### Facebook Messenger

Pesan halaman Facebook dan komentar postingan dalam satu inbox.

Yang diisi di aplikasi: Page ID, Page access token, App secret.

1. Buat aplikasi di developers.facebook.com dan hubungkan halaman Facebook.
2. Ajukan App Review untuk pages_messaging, pages_manage_metadata, pages_read_engagement, dan pages_manage_engagement.
3. Pasang URL webhook, langganan messages, messaging_postbacks, message_deliveries, message_reads, message_echoes, dan feed.

### Instagram

DM, balasan story, dan komentar Instagram. Mendukung balas komentar lalu lanjut ke DM.

Yang diisi di aplikasi: Instagram account ID, Access token, Instagram app secret.

1. Ubah akun Instagram menjadi Business atau Creator.
2. Di aplikasi Instagram, izinkan akses pesan untuk alat terhubung.
3. Buat aplikasi di developers.facebook.com, tambahkan Instagram Login, lalu ajukan App Review untuk instagram_business_manage_messages dan instagram_business_manage_comments.
4. Pasang URL webhook dan langganan messages, messaging_postbacks, messaging_seen, dan comments.

### Telegram Bot

Bot Telegram gratis tanpa peninjauan. Paling cepat dipasang.

Yang diisi di aplikasi: Token bot.

1. Buka @BotFather di Telegram, kirim /newbot, lalu salin tokennya.
2. Simpan di sini lalu tekan Uji koneksi. Webhook dipasang otomatis.

### LINE Official Account

Pesan LINE. Balasan cepat memakai kuota gratis, pesan dorong memakai kuota akun.

Yang diisi di aplikasi: Channel access token, Channel secret.

1. Buat LINE Official Account dan nyalakan Messaging API.
2. Salin channel secret dan token jangka panjang dari LINE Developers Console.
3. Pasang URL webhook, nyalakan Use webhook, dan matikan balasan otomatis bawaan LINE.

### Viber

Bot Viber. Bot baru hanya bisa dibuat lewat mitra Viber dan berbayar bulanan.

Yang diisi di aplikasi: Auth token, Nama pengirim.

1. Ajukan bot lewat mitra resmi Viber (biaya sekitar EUR 115 per bulan per bot).
2. Salin auth token, lalu tekan Uji koneksi. Webhook dipasang otomatis.

### TikTok DM

DM akun TikTok Business. Pelanggan harus menulis lebih dulu; jendela 48 jam, maksimal 10 pesan.

Yang diisi di aplikasi: Business ID (open_id), Access token, Refresh token (opsional), App ID, App secret.

1. Ubah akun TikTok menjadi Business dan izinkan DM dari semua orang.
2. Daftar di TikTok API for Business dan ajukan akses Business Messaging API.
3. Isi kunci di sini lalu tekan Uji koneksi.

### TikTok Shop & Tokopedia

Chat pembeli TikTok Shop dan Tokopedia lewat satu API layanan pelanggan.

Yang diisi di aplikasi: App key, App secret, Access token, Shop cipher, Shop ID (opsional).

1. Daftar di TikTok Shop Partner Center dan buat aplikasi.
2. Ajukan izin customer service lalu otorisasi toko.
3. Pasang URL webhook untuk kejadian pesan baru.

### Shopee Chat

Chat pembeli Shopee lewat aplikasi Seller In House milik toko sendiri.

Yang diisi di aplikasi: Partner ID, Partner key, Shop ID, Access token, Refresh token (opsional).

1. Daftar di open.shopee.com sebagai Seller In House System.
2. Minta izin SellerChat ke Account Manager toko Anda. Shopee memberi izin ini secara terbatas.
3. Pasang URL webhook dan nyalakan Webchat Push.

### Lazada Chat

Chat pembeli Lazada, diambil berkala dari Lazada Open Platform.

Yang diisi di aplikasi: App key, App secret, Access token.

1. Daftar di open.lazada.com sebagai aplikasi IM Chat in-house.
2. Minta seller ID di-whitelist lalu otorisasi toko.
3. Pesan diambil tiap menit lewat cron.

### Email (IMAP/SMTP)

Kotak masuk email tim menjadi percakapan, lengkap dengan subjek dan lampiran.

Yang diisi di aplikasi: Alamat email, Nama pengirim (opsional), Username (opsional), Kata sandi / app password, Server IMAP, Port IMAP (opsional), Server SMTP, Port SMTP (opsional).

1. Isi alamat, kata sandi, dan server email Anda.
2. Gmail: nyalakan verifikasi dua langkah lalu buat App Password.
3. Microsoft 365 butuh OAuth dan belum didukung.
4. Email baru diambil tiap menit lewat cron.

### SMS via Twilio

SMS dua arah di negara yang mendukung. Di Indonesia SMS Twilio hanya bisa keluar.

Yang diisi di aplikasi: Account SID, Auth token, Nomor / Sender ID / Messaging Service SID.

1. Buat akun Twilio dan beli nomor atau daftarkan sender ID.
2. Untuk Indonesia, sender ID harus didaftarkan dulu (sekitar 3 sampai 4 minggu).
3. Pasang URL webhook di nomor atau Messaging Service.

### SMS via Zenziva

SMS notifikasi dan OTP Indonesia. Hanya pesan keluar.

Yang diisi di aplikasi: Userkey, Passkey, Alamat API (opsional).

1. Daftar di zenziva.id dan isi saldo.
2. Salin userkey dan passkey dari dasbor.

### Live chat website

Widget chat untuk website Anda. Langsung aktif tanpa mendaftar ke pihak lain.

1. Simpan kanal, salin kode widget, lalu tempel sebelum penutup body di website Anda.

### Kanal kustom (API)

Hubungkan aplikasi Anda sendiri lewat webhook dua arah bertanda tangan.

Yang diisi di aplikasi: URL penerima pesan keluar, Kunci tanda tangan.

1. Siapkan endpoint di aplikasi Anda untuk menerima pesan keluar.
2. Kirim pesan masuk ke URL webhook di bawah dengan header X-Signature.
3. Format lengkap ada di menu Integrasi > Dokumentasi API.

## Selain kanal

| Layanan | Untuk apa | Yang perlu didaftarkan | Tempat mengisi |
|---|---|---|---|
| Anthropic, atau layanan lain dengan format chat completions | Agen AI, saran balasan, ringkasan, nilai mutu, baca bukti transfer | Kunci API sendiri. Biaya dibayar ke penyedianya | Menu Agen AI |
| Midtrans | Pembayaran online | Server key, dan pasang alamat notifikasi yang tampil di aplikasi | Pengaturan > Toko dan pembayaran |
| Xendit | Pembayaran online | Secret key dan webhook verification token | Pengaturan > Toko dan pembayaran |
| RajaOngkir (Komerce) | Ongkir JNE, J&T, SiCepat, dan lainnya | API key Shipping Cost dan ID kota asal | Pengaturan > Toko dan pembayaran |
| Meta Conversions API | Mengirim hasil penjualan ke iklan Meta | Dataset ID dan access token | Pengaturan > Iklan Meta |
| Twilio Voice | Klik untuk menelepon | Account SID, auth token, dan nomor | Pengaturan > Telepon |
| Email sistem | Lupa kata sandi dan laporan berkala | Akun SMTP, misalnya dari hosting | Berkas `.env` |

Tidak satu pun layanan di tabel ini diuji dengan akun sungguhan. Midtrans, Xendit, dan layanan AI diuji dengan server tiruan.
