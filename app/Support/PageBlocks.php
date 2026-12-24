<?php

namespace App\Support;

use App\Models\LeadForm;
use App\Models\Product;
use Illuminate\Support\Str;

/** Blok pembuat halaman. Satu daftar ini dipakai editor, landing page, dan email. */
class PageBlocks
{
    // @icons(circle-play, circle-question-mark, clipboard-list, columns-3, gallery-vertical, image, images, map-pin, newspaper, badge-dollar-sign, minus, mouse-pointer-click, move-vertical, package, quote, text, timer)
    /** kunci => [nama, ikon, untuk, kolom, isi awal]. Kolom: [kunci, label, jenis, pilihan]. */
    public static function all(): array
    {
        $align = ['align', 'Rata', 'select', ['left' => 'Kiri', 'center' => 'Tengah']];

        return [
            'hero' => ['Pembuka', 'gallery-vertical', 'both', [['title', 'Judul', 'text'], ['text', 'Kalimat penjelas', 'area'], ['button', 'Tulisan tombol', 'text'], ['url', 'Tautan tombol', 'url'], ['image', 'Gambar', 'image'], $align, ['tone', 'Latar', 'select', ['brand' => 'Warna utama', 'soft' => 'Abu muda', 'plain' => 'Polos']]], ['title' => 'Judul yang menjelaskan tawaran Anda', 'text' => 'Satu atau dua kalimat tentang manfaatnya.', 'button' => 'Hubungi kami', 'url' => '#formulir', 'align' => 'center', 'tone' => 'soft']],
            'text' => ['Teks', 'text', 'both', [['body', 'Isi', 'area', ['hint' => 'Bisa **tebal**, *miring*, daftar dengan tanda -, dan [tautan](https://...)']], $align], ['body' => 'Tulis isinya di sini.', 'align' => 'left']],
            'image' => ['Gambar', 'image', 'both', [['image', 'Gambar', 'image'], ['alt', 'Keterangan gambar', 'text'], ['url', 'Tautan saat ditekan', 'url']], []],
            'button' => ['Tombol', 'mouse-pointer-click', 'both', [['label', 'Tulisan', 'text'], ['url', 'Tautan', 'url'], $align], ['label' => 'Pesan sekarang', 'url' => '#formulir', 'align' => 'center']],
            'columns' => ['Kolom', 'columns-3', 'both', [['title', 'Judul bagian', 'text'], ['items', 'Kolom', 'items', [['title', 'Judul', 'text'], ['text', 'Isi', 'area'], ['image', 'Gambar', 'image']]]], ['title' => 'Kenapa memilih kami', 'items' => [['title' => 'Alasan pertama', 'text' => 'Penjelasan singkat.'], ['title' => 'Alasan kedua', 'text' => 'Penjelasan singkat.'], ['title' => 'Alasan ketiga', 'text' => 'Penjelasan singkat.']]]],
            'products' => ['Produk', 'package', 'both', [['title', 'Judul bagian', 'text'], ['ids', 'Produk', 'products']], ['title' => 'Produk pilihan', 'ids' => []]],
            'video' => ['Video', 'circle-play', 'landing', [['url', 'Tautan YouTube atau Vimeo', 'url']], []],
            'form' => ['Formulir', 'clipboard-list', 'landing', [['title', 'Judul bagian', 'text'], ['form', 'Formulir lead', 'form']], ['title' => 'Tinggalkan kontak Anda']],
            'faq' => ['Tanya jawab', 'circle-question-mark', 'landing', [['title', 'Judul bagian', 'text'], ['items', 'Pertanyaan', 'items', [['title', 'Pertanyaan', 'text'], ['text', 'Jawaban', 'area']]]], ['title' => 'Yang sering ditanyakan', 'items' => [['title' => 'Pertanyaan pertama', 'text' => 'Jawabannya.']]]],
            'quotes' => ['Kata pelanggan', 'quote', 'both', [['title', 'Judul bagian', 'text'], ['items', 'Kutipan', 'items', [['text', 'Kutipan asli pelanggan', 'area'], ['title', 'Nama', 'text']]]], ['title' => 'Kata pelanggan', 'items' => []]],
            'countdown' => ['Hitung mundur', 'timer', 'landing', [['title', 'Tulisan', 'text'], ['until', 'Sampai', 'datetime']], ['title' => 'Berakhir dalam']],
            'posts' => ['Artikel terbaru', 'newspaper', 'landing', [['title', 'Judul bagian', 'text'], ['count', 'Jumlah', 'select', ['3' => '3 artikel', '6' => '6 artikel', '9' => '9 artikel']]], ['title' => 'Dari blog kami', 'count' => '3']],
            'gallery' => ['Galeri', 'images', 'landing', [['title', 'Judul bagian', 'text'], ['items', 'Gambar', 'items', [['image', 'Gambar', 'image'], ['title', 'Keterangan', 'text']]]], ['title' => 'Galeri', 'items' => []]],
            'pricing' => ['Daftar harga', 'badge-dollar-sign', 'landing', [['title', 'Judul bagian', 'text'], ['items', 'Paket', 'items', [['title', 'Nama paket', 'text'], ['price', 'Harga', 'text'], ['text', 'Isi paket, satu per baris', 'area'], ['button', 'Tulisan tombol', 'text'], ['url', 'Tautan tombol', 'url']]]], ['title' => 'Pilih paket', 'items' => [['title' => 'Paket dasar', 'price' => 'Rp0', 'text' => "Isi pertama\nIsi kedua", 'button' => 'Pilih', 'url' => '#formulir']]]],
            'map' => ['Peta lokasi', 'map-pin', 'landing', [['title', 'Judul bagian', 'text'], ['address', 'Alamat atau nama tempat', 'text'], ['text', 'Jam buka dan petunjuk', 'area']], ['title' => 'Kunjungi kami']],
            'divider' => ['Garis', 'minus', 'both', [], []],
            'spacer' => ['Jarak', 'move-vertical', 'both', [['size', 'Tinggi', 'select', ['s' => 'Kecil', 'm' => 'Sedang', 'l' => 'Besar']]], ['size' => 'm']],
        ];
    }

    public static function templates(): array
    {
        $b = fn (string $t, array $x = []) => ['type' => $t, 'data' => $x + (self::all()[$t][4] ?? [])];

        return ['landing' => [
            'promo' => ['Promo produk', [$b('hero', ['title' => 'Promo akhir tahun', 'text' => 'Tulis tawaran dan batas waktunya.', 'button' => 'Lihat produk', 'url' => '#produk']), $b('countdown'), $b('products'), $b('faq'), $b('form')]],
            'lead' => ['Kumpulkan lead', [$b('hero'), $b('columns'), $b('form')]], 'tentang' => ['Tentang kami', [$b('hero', ['title' => 'Tentang kami', 'button' => '', 'url' => '']), $b('text'), $b('gallery'), $b('map')]], 'beranda' => ['Beranda situs', [$b('hero', ['button' => 'Lihat produk', 'url' => '#produk']), $b('columns'), $b('products'), $b('quotes'), $b('posts'), $b('map')]], 'kosong' => ['Mulai dari kosong', [$b('hero')]]],
            'post' => ['artikel' => ['Artikel', [$b('text', ['body' => "Tulis pembukanya di sini.\n\n## Subjudul\n\nLanjutkan isinya."])]]],
            'email' => ['kabar' => ['Kabar dan promo', [$b('hero', ['title' => 'Halo '.tv('nama_depan'), 'button' => 'Buka toko', 'url' => 'https://', 'tone' => 'brand']), $b('text'), $b('products'), $b('button', ['url' => 'https://'])]], 'surat' => ['Surat singkat', [$b('text', ['body' => 'Halo '.tv('nama_depan').",\n\nTulis kabarnya di sini.\n\nSalam,\n".tv('bisnis')])]]]];
    }

    /** Artikel memakai blok yang sama dengan halaman. */
    public static function kind(string $type): string
    {
        return $type === 'email' ? 'email' : 'landing';
    }

    /** Buang blok, kolom, dan tautan yang tidak dikenal sebelum disimpan. */
    public static function clean(array $blocks, string $type): array
    {
        $out = [];
        foreach (array_slice($blocks, 0, 60) as $b) {
            $def = self::all()[$b['type'] ?? ''] ?? null;
            if ($def && in_array($def[2], ['both', self::kind($type)], true)) {
                $out[] = ['type' => $b['type'], 'data' => self::fields($def[3], is_array($b['data'] ?? null) ? $b['data'] : [])];
            }
        }

        return $out;
    }

    private static function fields(array $defs, array $d): array
    {
        $o = [];
        foreach ($defs as [$k, , $t]) {
            $v = $d[$k] ?? null;
            $s = is_scalar($v) ? trim((string) $v) : '';
            $o[$k] = match ($t) {
                'items' => array_map(fn ($x) => self::fields(self::sub($defs, $k), is_array($x) ? $x : []), array_slice(is_array($v) ? array_values($v) : [], 0, 24)),
                'products' => array_slice(array_values(array_unique(array_map('intval', is_array($v) ? $v : []))), 0, 24),
                'form' => (int) $s ?: null,
                'url' => self::url($s), 'datetime' => preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}$/', $s) ? $s : null,
                'image' => self::image($s),
                'select' => mb_substr($s, 0, 20), 'area' => mb_substr($s, 0, 10000), default => mb_substr($s, 0, 500),
            };
        }

        return $o;
    }

    /** Hanya gambar yang diunggah bisnis ini sendiri. */
    public static function image(?string $s): ?string
    {
        return preg_match('#^media/'.Tenant::id().'/[\w/.-]+$#', (string) $s) && ! str_contains($s, '..') ? $s : null;
    }

    private static function sub(array $defs, string $k): array
    {
        return collect($defs)->first(fn ($d) => $d[0] === $k)[3];
    }

    public static function url(?string $s): ?string
    {
        $s = trim((string) $s);

        return $s !== '' && $s !== 'https://' && preg_match('~^(https?://|mailto:|tel:|#|/(?!/)|\{\{\s*link\s*\}\})~i', $s) ? mb_substr($s, 0, 500) : null;
    }

    public static function md(?string $s): string
    {
        return Str::markdown((string) $s, ['html_input' => 'escape', 'allow_unsafe_links' => false]);
    }

    /** Alamat pemutar untuk disematkan, atau null bila bukan YouTube atau Vimeo. */
    public static function embed(?string $u): ?string
    {
        return match (true) {
            (bool) preg_match('~^https?://(?:www\.|m\.)?(?:youtube\.com/(?:watch\?(?:.*&)?v=|embed/|shorts/)|youtu\.be/)([\w-]{11})~', (string) $u, $m) => 'https://www.youtube-nocookie.com/embed/'.$m[1],
            (bool) preg_match('~^https?://(?:www\.)?vimeo\.com/(\d+)~', (string) $u, $m) => 'https://player.vimeo.com/video/'.$m[1], default => null,
        };
    }

    /** Data yang dibutuhkan tampilan: produk dan formulir yang dipakai blok. */
    public static function context(array $blocks): array
    {
        $ids = collect($blocks)->where('type', 'products')->flatMap(fn ($b) => $b['data']['ids'] ?? [])->unique()->all();
        $forms = collect($blocks)->where('type', 'form')->pluck('data.form')->filter()->all();

        return ['products' => Product::whereIn('id', $ids)->where('is_active', true)->with('variants')->get()->keyBy('id'), 'forms' => LeadForm::whereIn('id', $forms)->where('is_active', true)->get()->keyBy('id')];
    }

    public static function web(array $blocks, array $theme, bool $edit = false): string
    {
        return view('site._web', ['blocks' => $blocks, 'theme' => $theme, 'ws' => Tenant::get(), 'edit' => $edit] + self::context($blocks))->render();
    }

    /** Email memakai tabel dan gaya di tiap elemen, karena banyak aplikasi email membuang CSS lain. */
    public static function email(array $blocks, array $theme, string $footer = '', bool $edit = false): string
    {
        return view('site._email', ['blocks' => $blocks, 'theme' => $theme, 'ws' => Tenant::get(), 'footer' => $footer, 'edit' => $edit] + self::context($blocks))->render();
    }
}
