# CRM dan Omnichannel Chat

Satu aplikasi untuk semua chat pelanggan, penjualan, layanan, toko, dan pemasaran. Dibuat untuk bisnis di Indonesia, dan seluruh tampilannya berbahasa Indonesia.

**Dibuat Oleh : Harindra Darmawan. Powered By Vibetool.Id**

![Inbox](docs/gambar/inbox.png)

| Ringkasan | Pipeline | Alur bot |
|---|---|---|
| ![Ringkasan](docs/gambar/ringkasan.png) | ![Pipeline](docs/gambar/pipeline.png) | ![Alur bot](docs/gambar/alur-bot.png) |

## Isi aplikasi

- **Omnichannel**: 17 penghubung kanal dalam satu inbox. WhatsApp resmi, Fonnte, Wablas, Instagram, Messenger, Telegram, LINE, Viber, TikTok, TikTok Shop dan Tokopedia, Shopee, Lazada, email, dua layanan SMS, live chat website, dan kanal kustom.
- **Inbox**: pembagian chat otomatis, catatan internal, balasan cepat, makro, pesan terjadwal, batal kirim, SLA, dan tanda siapa yang sedang membuka chat.
- **AI**: agen AI yang bisa mengecek pesanan, membuat pesanan, booking, dan tiket. Ada persetujuan manusia, jejak langkah, soal uji, dan daftar pertanyaan yang gagal dijawab.
- **Alur bot dan otomasi**: pembuat alur seret dan sambung dengan riwayat versi, 28 kejadian, dan 30 aksi.
- **CRM**: kontak, perusahaan, pipeline, skor lead, penawaran dengan tanda tangan, target, tugas, dan kunjungan sales dengan GPS.
- **Layanan**: tiket, pusat bantuan, portal pelanggan, survei CSAT, NPS, dan CES, serta penilaian mutu chat.
- **Toko**: katalog, checkout, ongkir, Midtrans, Xendit, transfer manual, voucher, loyalti, dan booking.
- **Pemasaran**: broadcast dengan uji A/B, segmen, rangkaian pesan, formulir lead, tautan chat, dan laporan iklan sampai pembelian.
- **Admin**: banyak bisnis dalam satu pemasangan, peran kustom, kode dua langkah, batas alamat IP, log audit, API, webhook, dan server MCP.

Perbandingan jujur dengan 44 produk pesaing, termasuk yang masih kalah, ada di [docs/perbandingan-pesaing.md](docs/perbandingan-pesaing.md).

## Yang perlu diketahui dulu

- **Belum ada kanal, pembayaran, atau layanan AI yang diuji dengan akun sungguhan.** Semuanya ditulis mengikuti dokumentasi, lalu diuji dengan server tiruan. Live chat website adalah pengecualian karena berjalan sendiri. Lihat [status tiap kanal](docs/pendaftaran-kanal.md#status-uji-tiap-kanal).
- **Mode demo selalu diberi tanda.** Kanal demo tidak mengirim apa pun ke luar, dan pesannya ditandai "simulasi".
- **Tanpa kunci AI**, agen AI memakai pencarian kata kunci di pengetahuan, bukan model bahasa.
- **Aplikasi HP** berupa halaman web yang bisa dipasang ke layar utama. Belum ada di Play Store atau App Store.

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
3. **Toko**: buka `/toko/toko-kopi-nusa`, belanja, lalu bayar simulasi.

## Memasang di Hostinger

Shared hosting cukup, asalkan ada PHP 8.3 dan MySQL. Tidak perlu VPS dan tidak perlu proses yang jalan terus.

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
8. **Notifikasi HP** (opsional): jalankan `php artisan crm:vapid`, salin hasilnya ke `.env`, lalu `php artisan optimize`.

Simpan salinan `APP_KEY` di tempat aman. Semua kunci kanal dienkripsi dengan kunci itu dan tidak bisa dibuka tanpanya.

Untuk memperbarui: `git pull`, `composer install --no-dev -o`, `php artisan migrate --force`, lalu `php artisan optimize`.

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
| Pembayaran | Midtrans atau Xendit | Perlu verifikasi usaha |
| AI | Anthropic atau layanan lain yang cocok | Mudah, bayar sesuai pemakaian |

## Kenapa aplikasi web Laravel

- Semua pesaing yang dibaca berbasis web, dan webhook kanal butuh server dengan alamat publik.
- Laravel berjalan di shared hosting biasa dengan satu cron, jadi biaya bulanannya kecil.
- Satu kode untuk komputer dan HP. Bila nanti dibuat aplikasi Android, API-nya sudah ada.

## Pengujian

```bash
php artisan test
```

GitHub Actions menjalankan uji yang sama di SQLite (PHP 8.3) dan MySQL 8 (PHP 8.4) setiap ada perubahan. Uji itu membuka semua halaman, memeriksa pemisahan data antar bisnis, izin tiap peran, bentuk pesan ke-17 kanal, pembayaran, booking, bot, AI, broadcast, SLA, API, dan live chat.

## Untuk pengembang

Susunan kode dan aturannya ada di [CLAUDE.md](CLAUDE.md). Setelah mengubah tampilan, jalankan `npm install` sekali lalu `npm run build`, dan ikutkan `public/build` ke commit.
