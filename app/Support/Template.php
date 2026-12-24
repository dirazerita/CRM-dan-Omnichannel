<?php

namespace App\Support;

/** Isi variabel {{nama}} di pesan, template, dan otomasi. */
class Template
{
    public static function variables(): array
    {
        return [
            'nama' => 'Nama pelanggan', 'nama_depan' => 'Nama depan', 'telepon' => 'Nomor HP', 'email' => 'Email', 'kota' => 'Kota', 'poin' => 'Poin loyalti',
            'agen' => 'Nama agen', 'bisnis' => 'Nama bisnis', 'salam' => 'Selamat pagi/siang/sore/malam', 'pesan' => 'Isi pesan terakhir',
            'pesanan.nomor' => 'Nomor pesanan', 'pesanan.total' => 'Total pesanan', 'pesanan.link' => 'Tautan invoice', 'pesanan.resi' => 'Nomor resi', 'pesanan.kurir' => 'Kurir',
            'deal.judul' => 'Judul deal', 'deal.nilai' => 'Nilai deal', 'tiket.nomor' => 'Nomor tiket', 'tiket.link' => 'Tautan tiket',
            'booking.layanan' => 'Layanan booking', 'booking.waktu' => 'Waktu booking',
        ];
    }

    public static function render(?string $text, array $ctx = [], array $vars = []): string
    {
        $text = (string) $text;
        if (! str_contains($text, '{{')) {
            return $text;
        }

        return preg_replace_callback('/\{\{\s*([a-z0-9_.]+)\s*\}\}/i', function ($m) use ($ctx, $vars) {
            $k = mb_strtolower($m[1]);
            if (array_key_exists($k, $vars)) {
                return is_scalar($vars[$k]) ? (string) $vars[$k] : '';
            }
            // Variabel template WhatsApp {{1}} dibiarkan.
            if (ctype_digit($k)) {
                return $m[0];
            }

            return (string) (self::value($k, $ctx) ?? '');
        }, $text);
    }

    private static function value(string $k, array $ctx): mixed
    {
        $c = $ctx['contact'] ?? null;
        $o = $ctx['order'] ?? null;
        $d = $ctx['deal'] ?? null;
        $t = $ctx['ticket'] ?? null;
        $b = $ctx['booking'] ?? null;
        if (str_starts_with($k, 'custom.')) {
            return data_get($c?->custom, substr($k, 7));
        }
        $h = (int) now(tz())->format('G');

        return match ($k) {
            'nama' => $c?->name, 'nama_depan' => $c?->firstName(), 'telepon' => $c?->phone, 'email' => $c?->email, 'kota' => $c?->city, 'poin' => $c?->points,
            'agen' => ($ctx['user'] ?? auth()->user() ?? $ctx['conversation']?->assignee ?? null)?->name, 'bisnis' => Tenant::get()?->name,
            'salam' => $h < 11 ? 'Selamat pagi' : ($h < 15 ? 'Selamat siang' : ($h < 18 ? 'Selamat sore' : 'Selamat malam')),
            'pesan' => $ctx['message']?->body ?? null,
            'pesanan.nomor' => $o?->number, 'pesanan.total' => $o ? rupiah($o->total) : null, 'pesanan.link' => $o?->url(), 'pesanan.resi' => $o?->awb, 'pesanan.kurir' => $o?->courier ? strtoupper($o->courier) : null,
            'deal.judul' => $d?->title, 'deal.nilai' => $d ? rupiah($d->value) : null,
            'tiket.nomor' => $t?->number, 'tiket.link' => $t ? route('public.ticket', $t->token) : null,
            'booking.layanan' => $b?->service?->name, 'booking.waktu' => $b ? waktu($b->starts_at, 'l, j F Y H:i') : null,
            default => data_get($ctx['data'] ?? [], $k),
        };
    }
}
