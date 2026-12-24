# Pendaftaran kanal

Semua kunci di halaman ini harus dibuat dengan akun bisnis Anda sendiri. Isi kuncinya di aplikasi, menu **Pengaturan > Kanal chat**. Jangan pernah menyimpannya di repo ini. Di basis data, kunci disimpan terenkripsi.

Selama kunci belum ada, setiap kanal bisa ditambahkan dalam **mode demo**. Mode demo tidak mengirim apa pun ke luar dan selalu diberi tanda "Demo" atau "Simulasi".

## Status uji tiap kanal

| Kanal | Sumber bentuk pesannya | Uji dengan server tiruan | Uji dengan akun sungguhan |
|---|---|---|---|
| Live chat website | Buatan sendiri | Ya, juga dicoba di peramban | Ya, kanal ini memang berjalan sendiri |
| WhatsApp Cloud API | Dokumentasi resmi Meta | Ya: terima, kirim, tombol, template, status baca, carousel, formulir, grup, satu nomor di HP dan API, panggilan suara | Belum |
| Instagram, Messenger | Dokumentasi resmi Meta | Ya: terima, kirim, komentar | Belum |
| Telegram, LINE | Dokumentasi resmi | Ya: terima, kirim | Belum |
| SMS Twilio | Dokumentasi resmi | Ya: terima, kirim | Belum |
| Fonnte | Dokumentasi resmi | Ya: terima, kirim | Belum |
| Wablas | Dokumentasi resmi untuk kirim; bentuk webhook masuk belum pasti | Ya: terima, kirim | Belum |
| Kanal kustom | Buatan sendiri | Ya | Belum |
| Viber | Dokumentasi resmi | Ya: terima, kirim | Belum |
| TikTok, TikTok Shop dan Tokopedia, Shopee, Lazada | Pustaka sumber terbuka, karena dokumentasi resminya tidak bisa dibaca | Ya: terima, kirim, memakai bentuk pesan dari pustaka itu | Belum, dan paling mungkin perlu disesuaikan |
| Email (IMAP dan SMTP) | Standar umum | Ya: baca isi email dan kirim lewat SMTP. Masuk ke kotak IMAP belum | Belum |
| X, WeChat, Ulasan Google | Dokumentasi resmi | Ya: terima, kirim | Belum |
| Email Microsoft 365 | Dokumentasi resmi Microsoft Graph | Ya: sambung akun, terima, kirim | Belum |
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

### DM X (Twitter)

DM akun X. X menagih setiap DM yang masuk dan keluar.

Yang diisi di aplikasi: OAuth 2.0 Client ID, OAuth 2.0 Client Secret, Bearer token aplikasi.

1. Buat aplikasi di console.x.com dan isi saldo pemakaian API.
2. Nyalakan OAuth 2.0 jenis Web App, izin Read, write, and Direct Messages, lalu tempel alamat balik yang tampil di halaman kanal ini.
3. Simpan kanal, tekan Hubungkan akun, lalu tekan Uji sambungan supaya webhook terdaftar.

### WeChat Official Account

Pesan akun resmi WeChat. Paling banyak lima balasan dalam 48 jam setelah pelanggan menulis.

Yang diisi di aplikasi: AppID, AppSecret, Token.

1. Siapkan Service Account WeChat yang sudah terverifikasi.
2. Masukkan alamat IP server ini ke daftar putih WeChat.
3. Di Basic Configuration, tempel URL webhook dan token yang sama, lalu pilih mode Plaintext.

### Ulasan Google

Ulasan Google Maps masuk ke inbox dan dibalas dari sini. Balasannya tampil publik.

Yang diisi di aplikasi: OAuth Client ID, OAuth Client secret, ID lokasi (opsional).

1. Verifikasi Profil Bisnis di Google.
2. Ajukan akses Business Profile API untuk proyek Google Cloud Anda, lalu aktifkan API ulasan, account management, dan business information.
3. Buat OAuth client jenis Web dan tempel alamat balik yang tampil di halaman kanal ini.
4. Simpan kanal lalu tekan Hubungkan akun. Ulasan baru dicek tiap 15 menit.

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
3. Microsoft 365 dan Outlook punya kanal sendiri: Email Microsoft 365.
4. Email baru diambil tiap menit lewat cron.

### Email Microsoft 365

Email Microsoft 365, Outlook.com, dan Hotmail lewat Microsoft Graph, tanpa kata sandi aplikasi.

Yang diisi di aplikasi: Application (client) ID, Client secret, Tenant ID (opsional).

1. Buka Microsoft Entra admin center, buat App registration jenis Web.
2. Tempel alamat balik (redirect URI) yang tampil di halaman kanal ini.
3. Tambahkan izin Microsoft Graph delegated: Mail.ReadWrite, Mail.Send, User.Read, dan offline_access.
4. Simpan kanal, lalu tekan Hubungkan akun dan masuk dengan kotak surat tim.
5. Email baru diambil tiap menit lewat cron.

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
| Twilio | Call center, telepon di peramban, menu suara, dan agen suara AI | Account SID, auth token, nomor, dan API key. Bisa memakai trunk SIP sendiri untuk telepon keluar | Pengaturan > Telepon |
| Layanan pesan suara menjadi teks | Voice note yang bisa dibaca dan dijawab AI | Kunci API layanan transkripsi | Menu Agen AI |
| Shopee, TikTok Shop, Lazada | Sinkron stok dan pesanan | Izin produk dan pesanan di aplikasi developer yang sama dengan kanal chatnya | Menu Produk, bagian Marketplace |
| Midtrans atau Xendit, transaksi berulang | Debit kartu otomatis untuk langganan | Persetujuan fitur kartu berulang dari penyedianya, lalu nyalakan di aplikasi | Pengaturan > Toko dan pembayaran |
| Google Workspace, Microsoft Entra, Okta, dan sejenisnya | Masuk lewat SSO | OpenID Connect: client ID dan client secret. SAML: metadata XML dari penyedia, serta entity ID dan alamat ACS yang tampil di aplikasi | Pengaturan > Masuk dengan SSO |
| Domain sendiri untuk situs | Situs dan blog di alamat bisnis Anda | Domain yang diparkir ke hosting aplikasi, dengan SSL | Situs & email > Menu dan domain |
| Firebase dan Apple Push | Notifikasi seketika di aplikasi HP | Lihat bagian di bawah | Pengaturan > Paket dan penyewa |
| 46 aplikasi lain, seperti Accurate, Jurnal, Google Sheets, iklan formulir Meta | Kirim dan terima data otomatis | Tiap aplikasi menampilkan langkahnya sendiri | Pengaturan > Toko aplikasi |
| Google Play Console, Apple Developer | Menerbitkan aplikasi HP | Akun developer atas nama Anda, berbayar | Di luar aplikasi, lihat README |
| Email sistem | Lupa kata sandi dan laporan berkala | Akun SMTP, misalnya dari hosting | Berkas `.env` |

Tidak satu pun layanan di tabel ini diuji dengan akun sungguhan. Midtrans, Xendit, Twilio, marketplace, SSO, aplikasi lain, dan layanan AI diuji dengan server tiruan. Nama paket, harga, dan syarat pendaftaran bisa berubah, jadi ikuti yang tertulis di situs penyedianya.

## Notifikasi aplikasi HP

Tanpa langkah ini aplikasi tetap jalan. Android memeriksa kabar sendiri tiap sekitar 15 menit saat ditutup, dan panggilan masuk tidak berdering di HP.

**Android, lewat Firebase (gratis):**

1. Buat proyek di console.firebase.google.com.
2. Tambah aplikasi Android dengan nama paket `id.vibetool.crm`, lalu unduh `google-services.json`. Untuk APK percobaan, tambah juga `id.vibetool.crm.debug`.
3. Buka Project settings, Service accounts, lalu Generate new private key. Hasilnya satu berkas JSON.
4. Unggah kedua berkas itu di menu Pengaturan > Paket dan penyewa.

**iPhone, lewat Apple (akun berbayar):**

1. Di Apple Developer, buat App ID `id.vibetool.crm` dan nyalakan Push Notifications.
2. Buka Keys, buat kunci dengan Apple Push Notifications, lalu unduh berkas `.p8`. Berkas ini hanya bisa diunduh sekali.
3. Unggah berkas itu bersama Key ID dan Team ID di menu yang sama.

Kunci disimpan terenkripsi di server dan tidak ikut masuk repo. Aplikasi HP mengambil pengaturannya sendiri setelah masuk, jadi tidak perlu dibangun ulang. Isi notifikasi lewat server Google dan Apple, jadi isinya dibuat singkat.

## Blibli dan Bukalapak

**Blibli:** daftar di seller-api.blibli.com untuk mendapat API client ID dan key, lalu hubungkan toko ke client itu di Blibli Seller Center dan salin seller key. Isi di Toko aplikasi > Chat Blibli. Blibli membatasi 10 kali buka per jam untuk tiap toko.

**Bukalapak:** tidak ada yang perlu didaftarkan. Penjualan barang fisiknya ditutup pada Februari 2025.
