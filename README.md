# CRM dan Omnichannel Chat

Satu aplikasi untuk semua chat pelanggan, penjualan, layanan, toko, dan pemasaran. Dibuat untuk bisnis di Indonesia, dan seluruh tampilannya berbahasa Indonesia.

**Dibuat Oleh : Harindra Darmawan. Powered By Vibetool.Id**

![Inbox](docs/gambar/inbox.png)

| Ringkasan | Pipeline | Alur bot |
|---|---|---|
| ![Ringkasan](docs/gambar/ringkasan.png) | ![Pipeline](docs/gambar/pipeline.png) | ![Alur bot](docs/gambar/alur-bot.png) |

## Isi aplikasi

- **Omnichannel**: 21 penghubung kanal dalam satu inbox. WhatsApp resmi, Fonnte, Wablas, Instagram, Messenger, Telegram, LINE, Viber, TikTok, X, WeChat, ulasan Google, TikTok Shop dan Tokopedia, Shopee, Lazada, email biasa, email Microsoft 365, dua layanan SMS, live chat website, dan kanal kustom.
- **WhatsApp lengkap**: template, tombol, carousel, formulir (Flows), grup, satu nomor di HP dan API, dan panggilan suara.
- **Call center**: telepon di peramban, menu suara (IVR), antrean, daftar telepon otomatis, papan pantau, dengar dan bisiki petugas, rekaman, dan agen suara AI.
- **Aplikasi HP**: Android (Kotlin, Compose) dan iOS (SwiftUI) di folder `android` dan `ios`, dengan notifikasi seketika, layar telepon, dan tanda tangan pelanggan.
- **Inbox**: pembagian chat otomatis, catatan internal, balasan cepat, makro, pesan terjadwal, batal kirim, SLA, dan tanda siapa yang sedang membuka chat.
- **AI**: agen AI yang bisa mengecek pesanan, membuat pesanan, booking, dan tiket. Ada persetujuan manusia, jejak langkah, soal uji, dan daftar pertanyaan yang gagal dijawab. Pesan suara diubah menjadi teks, dan laporan bisa ditanya dengan bahasa biasa.
- **Alur bot dan otomasi**: pembuat alur seret dan sambung dengan riwayat versi, 28 kejadian, dan 30 aksi.
- **CRM**: kontak, perusahaan, pipeline, skor lead, penawaran dengan tanda tangan, target, komisi, prediksi menang, tugas, pemindai kartu nama, serta kunjungan sales dengan GPS, rute, dan tanda tangan pelanggan.
- **Layanan**: tiket, pusat bantuan, portal pelanggan, survei CSAT, NPS, dan CES, penilaian mutu chat, dan forum komunitas.
- **Toko**: katalog dengan variasi, banyak gudang, label kirim, checkout, ongkir, Midtrans, Xendit, transfer manual, voucher, loyalti, booking, langganan dengan debit kartu otomatis, kelas online, serta sinkron stok dan pesanan marketplace.
- **Pemasaran**: broadcast dengan uji A/B, segmen, rangkaian pesan, pembuat situs dengan menu, blog, dan domain sendiri, desain email, formulir lead, tautan chat, dan laporan iklan sampai pembelian.
- **Admin**: banyak bisnis dalam satu pemasangan, peran kustom, paket untuk penyewa, kode dua langkah, SSO (OpenID Connect dan SAML), batas alamat IP, log audit, API, webhook, server MCP, dan toko aplikasi berisi 46 integrasi.

Perbandingan jujur dengan 44 produk pesaing, termasuk yang masih kalah, ada di [docs/perbandingan-pesaing.md](docs/perbandingan-pesaing.md).

## Yang perlu diketahui dulu

- **Belum ada kanal, telepon, pembayaran, marketplace, integrasi, atau layanan AI yang diuji dengan akun sungguhan.** Semuanya ditulis mengikuti dokumentasi, lalu diuji dengan server tiruan. Live chat website adalah pengecualian karena berjalan sendiri. Lihat [status tiap kanal](docs/pendaftaran-kanal.md#status-uji-tiap-kanal).
- **Mode demo selalu diberi tanda.** Kanal demo tidak mengirim apa pun ke luar, dan pesannya ditandai "simulasi".
- **Tanpa kunci AI**, agen AI memakai pencarian kata kunci di pengetahuan, bukan model bahasa.
- **Aplikasi HP** belum ada di Play Store atau App Store, dan belum dicoba di HP sungguhan. Uji otomatisnya di emulator Android dan simulator iPhone. Halaman webnya juga bisa dipasang ke layar utama.

## Mencoba di komputer

Butuh PHP 8.3 atau lebih baru (ekstensi `pdo_sqlite`, `mbstring`, `gd`, `intl`, `zip`) dan Composer. Node tidak perlu, karena berkas tampilannya sudah jadi di `public/build`.

```bash
git clone https://github.com/dirazerita/CRM-dan-Omnichannel.git
cd CRM-dan-Omnichannel
composer install
cp .env.example .env
php artisan key:generate
touch database/database.sqlite
php artisan migrate --seed
php artisan storage:link
php artisan serve
```

Buka `http://localhost:8000`, lalu masuk dengan salah satu akun contoh. Kata sandi semuanya `demo12345`.

| Email | Peran |
|---|---|
| `owner@demo.test` | Pemilik, bisa semuanya |
| `supervisor@demo.test` | Supervisor |
| `cs@demo.test` dan `cs2@demo.test` | Agen CS |
| `sales@demo.test` | Sales |

Di jendela terminal lain, jalankan `php artisan schedule:work` supaya pesan terjadwal, broadcast, SLA, dan pengingat berjalan.

Yang seru dicoba pertama:

1. **Simulator** (ikon labu di Inbox): berpura-pura menjadi pelanggan, lihat bot dan AI menjawab.
2. **Live chat**: menu Pengaturan > Kanal chat > Live chat website > Coba.
3. **Telepon**: menu Telepon > Telepon latihan, menelepon sebagai pelanggan tanpa akun apa pun.
4. **Situs**: menu Situs & email, ubah isinya, lalu buka `/situs/toko-kopi-nusa` dan blognya di `/situs/toko-kopi-nusa/blog`.
5. **Toko**: buka `/toko/toko-kopi-nusa`, belanja, lalu bayar simulasi.

## Memasang di Hostinger

Shared hosting cukup, asalkan ada PHP 8.3 dan MySQL. Tidak perlu VPS dan tidak perlu proses yang jalan terus.

Cara tercepat memakai paket siap pasang `crm-omnichannel-web` dari halaman [Releases](https://github.com/dirazerita/CRM-dan-Omnichannel/releases). Semua pustakanya sudah ada di dalam, jadi pada langkah 2 cukup unggah dan ekstrak di luar `public_html`, tanpa Composer. Isinya ada di folder `crm-omnichannel`, jadi ganti `~/crm` di langkah lain dengan `~/crm-omnichannel`.

1. **Basis data**: buat database MySQL di hPanel, catat nama, pengguna, dan kata sandinya.
2. **Berkas**: taruh proyek di luar `public_html`, misalnya `~/crm`, lewat Git atau SSH. Jalankan `composer install --no-dev --optimize-autoloader`.
3. **Alamat**: arahkan domain atau subdomain ke folder `~/crm/public`. Bila folder tujuan tidak bisa diganti, hapus folder domain yang masih kosong lalu buat tautan: `ln -s ~/crm/public ~/domains/domain-anda/public_html`.
4. **Pengaturan**: salin `.env.example` menjadi `.env`, lalu isi:

   ```ini
   APP_ENV=production
   APP_DEBUG=false
   APP_URL=https://crm.domain-anda.com
   SHOW_DEMO_LOGIN=false
   DB_CONNECTION=mysql
   DB_HOST=127.0.0.1
   DB_DATABASE=...
   DB_USERNAME=...
   DB_PASSWORD=...
   MAIL_MAILER=smtp
   ```

5. **Pasang**:

   ```bash
   php artisan key:generate
   php artisan migrate --force
   php artisan storage:link
   php artisan optimize
   ```

   Jangan memakai `--seed` di server sungguhan, karena akan membuat akun contoh dengan kata sandi yang diketahui umum.

6. **Cron**: tambahkan satu baris di hPanel > Cron Jobs, tiap menit:

   ```bash
   cd ~/crm && php artisan schedule:run >> /dev/null 2>&1
   ```

7. **Akun pertama**: buka alamat aplikasi, daftar sebagai pemilik bisnis, lalu ubah `ALLOW_REGISTRATION=false` dan jalankan `php artisan optimize` lagi.
8. **Notifikasi di peramban** (opsional): jalankan `php artisan crm:vapid`, salin hasilnya ke `.env`, lalu `php artisan optimize`.

Notifikasi seketika untuk aplikasi Android dan iOS diatur di menu Pengaturan > Paket dan penyewa, lihat [pendaftaran](docs/pendaftaran-kanal.md#notifikasi-aplikasi-hp). Domain sendiri untuk situs penyewa cukup diparkir ke folder yang sama, lalu ditulis di menu Situs & email > Menu dan domain.

Simpan salinan `APP_KEY` di tempat aman. Semua kunci kanal dienkripsi dengan kunci itu dan tidak bisa dibuka tanpanya.

Untuk memperbarui paket siap pasang: cadangkan basis data, timpa berkas lama dengan isi paket baru tanpa menghapus `.env` dan `storage`, lalu jalankan `php artisan migrate --force` dan `php artisan optimize`.

Untuk memperbarui lewat Git: `git pull`, `composer install --no-dev -o`, `php artisan migrate --force`, lalu `php artisan optimize`.

Langkah Hostinger ini ditulis dari kebutuhan aplikasinya dan belum dicoba langsung di akun Hostinger.

## Yang harus didaftarkan

Setiap kanal memakai akun bisnis Anda sendiri. Langkah lengkapnya ada di [docs/pendaftaran-kanal.md](docs/pendaftaran-kanal.md). Ringkasnya:

| Kebutuhan | Daftar di | Perkiraan kerumitan |
|---|---|---|
| Live chat website | Tidak perlu daftar | Tempel satu baris kode |
| Telegram | @BotFather | Paling mudah |
| WhatsApp resmi, Instagram, Messenger | developers.facebook.com | Perlu verifikasi bisnis dan tinjauan aplikasi |
| Fonnte, Wablas | Situs masing-masing | Mudah, tetapi nomor berisiko diblokir WhatsApp |
| LINE, Viber, TikTok | Situs masing-masing | Sedang, TikTok perlu pengajuan akses |
| Shopee, Lazada, TikTok Shop dan Tokopedia | Portal developer masing-masing | Sulit, izin chat diberikan terbatas |
| X, WeChat, ulasan Google, Microsoft 365 | Situs masing-masing | Sedang sampai sulit, X berbayar per pesan |
| Telepon dan call center | Twilio, atau trunk SIP sendiri | Sedang, nomor Indonesia perlu dokumen usaha |
| Aplikasi HP di toko aplikasi | Google Play Console dan Apple Developer | Berbayar, dengan akun milik Anda |
| Notifikasi seketika di aplikasi HP | Firebase dan Apple Developer | Firebase gratis, Apple berbayar |
| Pembayaran | Midtrans atau Xendit | Perlu verifikasi usaha |
| Debit kartu otomatis | Midtrans atau Xendit | Perlu persetujuan transaksi berulang |
| AI | Anthropic atau layanan lain yang cocok | Mudah, bayar sesuai pemakaian |

## Kenapa aplikasi web Laravel

- Semua pesaing yang dibaca berbasis web, dan webhook kanal butuh server dengan alamat publik.
- Laravel berjalan di shared hosting biasa dengan satu cron, jadi biaya bulanannya kecil.
- Satu server melayani web, aplikasi Android, dan aplikasi iOS.

## Aplikasi Android dan iOS

Keduanya aplikasi asli yang meminta alamat server saat pertama dibuka, lalu masuk dengan akun yang sama. Pengguna SSO masuk dengan kode sambung dari menu Profil di web. Isinya ringkasan, inbox dan balas chat, kontak, pipeline, tugas, telepon, serta kunjungan dengan tanda tangan pelanggan. Menu lain dibuka lewat web.

**Android** (butuh JDK 17 dan Android SDK):

```bash
cd android
./gradlew assembleDebug
```

Hasilnya `app/build/outputs/apk/debug/app-debug.apk`. Untuk Play Store, buat kunci tanda tangan sendiri, simpan keterangannya di `android/kunci.properties` (`berkas`, `sandi`, `nama`, `sandiKunci`), lalu jalankan `./gradlew bundleRelease`. Berkas kunci tidak ikut masuk repo.

**iOS** (butuh Mac dengan Xcode dan [XcodeGen](https://github.com/yonaskolb/XcodeGen)):

```bash
cd ios
xcodegen generate
open CRM.xcodeproj
```

Pilih tim Apple Developer Anda di Xcode sebelum memasang ke iPhone. Notifikasi seketika di iPhone butuh akun Apple Developer berbayar. Tanpa itu aplikasi tetap jalan dan memeriksa kabar sendiri.

APK percobaan ada di halaman [Releases](https://github.com/dirazerita/CRM-dan-Omnichannel/releases). APK dan gambar layar terbaru juga dibuat otomatis oleh GitHub Actions "Aplikasi HP".

## Pengujian

```bash
php artisan test
```

GitHub Actions menjalankan uji yang sama di SQLite (PHP 8.3) dan MySQL 8 (PHP 8.4) setiap ada perubahan. Uji itu membuka semua halaman, memeriksa pemisahan data antar bisnis, izin tiap peran, bentuk pesan ke-21 kanal, telepon, pembayaran, marketplace, langganan, booking, bot, AI, broadcast, SLA, SSO, debit kartu, notifikasi HP, situs, integrasi, API, dan live chat.

## Membuat rilis

Tulis catatannya di `docs/rilis/v<versi>.md`, lalu jalankan GitHub Actions "Rilis" dengan versi itu. Alurnya mengulang semua uji, membuat paket web, memasangnya di folder kosong dengan MySQL dan MariaDB, lalu menerbitkan rilis beserta `SHA256SUMS`. Rilis tidak terbit bila ada satu uji yang gagal.

## Untuk pengembang

Susunan kode dan aturannya ada di [CLAUDE.md](CLAUDE.md). Setelah mengubah tampilan, jalankan `npm install` sekali lalu `npm run build`, dan ikutkan `public/build` ke commit.
