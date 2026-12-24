# Panduan kode

Aplikasi CRM dan omnichannel. Laravel 13, Blade, Alpine, Tailwind 4, MySQL di server dan SQLite untuk lokal. Semua teks yang dibaca pengguna berbahasa Indonesia.

## Aturan

- Teks merek tidak boleh diubah: `Dibuat Oleh : Harindra Darmawan. Powered By Vibetool.Id`. Dipasang lewat komponen `<x-brand>`; uji otomatis memeriksanya di semua halaman.
- Setiap model milik bisnis memakai `BelongsToWorkspace`. Tanpa ruang kerja aktif (`App\Support\Tenant`), kueri tidak mengembalikan apa pun. Validasi ID dari formulir memakai `$this->own('tabel')` atau `$this->member()`.
- Jangan pernah menandai kanal atau pembayaran simulasi sebagai sungguhan. Kanal demo memakai `Drivers\Demo` dan pesannya `is_simulated`.
- Harga, ongkir, dan status bayar selalu dihitung di server. Notifikasi pembayaran wajib diperiksa tanda tangan dan jumlahnya.
- Alamat dari pengguna dipanggil lewat `App\Support\SafeHttp`, yang menolak alamat jaringan internal.
- Rahasia disimpan lewat `Workspace::putSecrets` atau `Channel::credentials` (terenkripsi), tidak pernah di repo.
- Hosting tujuan tidak punya proses latar. Kiriman keluar memakai `defer()`, dan pekerjaan berkala masuk `App\Services\Scheduler`.

## Letak kode

| Bagian | Tempat |
|---|---|
| Kanal: daftar, kolom, langkah daftar | `app/Omni/ChannelTypes.php` |
| Kanal: kirim, terima, tanda tangan | `app/Omni/Drivers` |
| Pesan masuk dan keluar | `app/Omni/Inbound.php`, `app/Omni/Outbound.php` |
| Bot, otomasi, aksi | `app/Services/{BotDispatcher,FlowEngine,Automation,Actions}.php` |
| AI | `app/Ai` (`Llm` pintu ke model, `Toolbox` alat, `Knowledge` pencarian) |
| Kejadian dan webhook keluar | `app/Services/EventBus.php` |
| Toko, pembayaran, booking, broadcast, SLA | `app/Services` |
| Halaman publik dan webhook masuk | `app/Http/Controllers/PublicSite` |
| Isi halaman Pengaturan | `app/Support/SettingSections.php` |
| JavaScript | `resources/js` (`inbox`, `flow`, `widget`, `parts`, `core`) dan `public/widget.js` |

Menambah kanal: buat kelas driver, daftarkan di `ChannelTypes`, lalu tambah uji di `tests/Feature/ChannelTest.php`.

## Blade

- Direktif yang menempel pada huruf tidak dikompilasi. Beri spasi sebelum `@`.
- Variabel template seperti `{{nama}}` ditulis `@{{nama}}` di isi halaman, dan `tv('nama')` di atribut komponen.
- Ikon: `<x-i name="...">`. Setelah memakai ikon atau kelas baru, jalankan `npm run build`.

## Uji

`php artisan test`. Panggilan ke luar yang tidak dipalsukan akan menggagalkan uji. Data contoh: `php artisan migrate:fresh --seed`.
