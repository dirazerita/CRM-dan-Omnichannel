<?php

namespace App\Ai;

use App\Models\AiAction;
use App\Models\AiAgent;
use App\Models\AiRun;
use App\Models\Conversation;
use App\Models\Order;
use App\Models\Product;
use App\Models\Service;
use App\Services\Actions;
use App\Services\Bookings;
use App\Services\Deals;
use App\Services\Orders;
use App\Services\Tickets;
use Illuminate\Support\Str;

/** Alat yang boleh dipakai agen AI. Semuanya dibatasi ke pelanggan yang sedang mengobrol. */
class Toolbox
{
    /** kunci => [label, keterangan untuk model, properti, wajib, mengubah data] */
    public static function all(): array
    {
        $s = fn ($d) => ['type' => 'string', 'description' => $d];

        return [
            'cari_pengetahuan' => ['Cari di pengetahuan', 'Cari jawaban di basis pengetahuan bisnis. Selalu pakai sebelum menjawab pertanyaan tentang kebijakan, layanan, jam buka, atau cara kerja.', ['pertanyaan' => $s('Kata kunci atau pertanyaan pelanggan')], ['pertanyaan'], false],
            'cari_produk' => ['Cari produk dan stok', 'Cari produk beserta harga dan stok terbaru.', ['kata_kunci' => $s('Nama atau jenis produk')], ['kata_kunci'], false],
            'cek_pesanan' => ['Cek status pesanan', 'Lihat pesanan milik pelanggan ini. Kosongkan nomor untuk melihat pesanan terakhir.', ['nomor' => $s('Nomor pesanan')], [], false],
            'cek_jadwal' => ['Cek jadwal booking', 'Lihat waktu kosong untuk layanan pada tanggal tertentu.', ['layanan' => $s('Nama layanan'), 'tanggal' => $s('Format YYYY-MM-DD')], ['layanan', 'tanggal'], false],
            'simpan_data_kontak' => ['Simpan data pelanggan', 'Simpan data yang disebut pelanggan tentang dirinya.', ['kolom' => ['type' => 'string', 'enum' => ['nama', 'telepon', 'email', 'kota', 'alamat', 'kebutuhan', 'anggaran'], 'description' => 'Jenis data'], 'nilai' => $s('Isi data')], ['kolom', 'nilai'], true],
            'beri_label' => ['Beri label pelanggan', 'Tandai pelanggan dengan label singkat, misalnya "hot lead".', ['label' => $s('Nama label')], ['label'], true],
            'buat_pesanan' => ['Buat pesanan', 'Buat pesanan dan tautan pembayaran setelah pelanggan jelas menyetujui barang, jumlah, dan alamat.', ['barang' => ['type' => 'array', 'items' => ['type' => 'object', 'properties' => ['nama' => $s('Nama produk persis'), 'variasi' => $s('Nama variasi persis bila produknya punya variasi, kosongkan bila tidak'), 'jumlah' => ['type' => 'integer']], 'required' => ['nama', 'jumlah'], 'additionalProperties' => false]], 'nama_penerima' => $s('Nama penerima'), 'alamat' => $s('Alamat lengkap')], ['barang', 'alamat'], true],
            'buat_booking' => ['Buat booking', 'Pesan jadwal layanan setelah pelanggan menyetujui waktunya.', ['layanan' => $s('Nama layanan'), 'waktu' => $s('Format YYYY-MM-DD HH:MM')], ['layanan', 'waktu'], true],
            'buat_deal' => ['Buat deal penjualan', 'Catat peluang penjualan untuk tim sales.', ['judul' => $s('Judul singkat'), 'nilai' => ['type' => 'number', 'description' => 'Perkiraan nilai rupiah']], ['judul'], true],
            'buat_tiket' => ['Buat tiket keluhan', 'Catat keluhan yang harus ditindaklanjuti tim.', ['judul' => $s('Judul singkat'), 'keterangan' => $s('Isi keluhan'), 'prioritas' => ['type' => 'string', 'enum' => ['low', 'normal', 'high', 'urgent'], 'description' => 'Tingkat prioritas']], ['judul', 'keterangan'], true],
            'serahkan_ke_manusia' => ['Serahkan ke manusia', 'Hentikan AI dan panggil petugas. Pakai bila pelanggan meminta manusia, marah, atau jawabannya tidak ada di pengetahuan.', ['alasan' => $s('Alasan singkat'), 'ringkasan' => $s('Ringkasan percakapan untuk petugas')], ['alasan'], false],
        ];
    }

    public static function definitions(AiAgent $agent): array
    {
        $allowed = array_merge(['cari_pengetahuan', 'serahkan_ke_manusia'], $agent->tools ?? []);

        return collect(self::all())->only($allowed)->map(fn ($t, $k) => ['name' => $k, 'description' => $t[1], 'schema' => ['type' => 'object', 'properties' => $t[2], 'required' => $t[3], 'additionalProperties' => false]])->values()->all();
    }

    /** Jalankan alat, atau tahan dulu bila butuh persetujuan manusia. */
    public static function call(string $tool, array $args, Conversation $c, AiAgent $agent, AiRun $run, bool $dry = false): string
    {
        $def = self::all()[$tool] ?? null;
        if (! $def || ! in_array($tool, array_merge(['cari_pengetahuan', 'serahkan_ke_manusia'], $agent->tools ?? []), true)) {
            return 'Alat tidak tersedia.';
        }
        if ($dry && $def[4]) {
            return 'Simulasi: tindakan ini akan dijalankan saat percakapan asli.';
        }
        if ($def[4] && in_array($tool, $agent->approval_tools ?? [], true)) {
            AiAction::create(['ai_run_id' => $run->id, 'ai_agent_id' => $agent->id, 'conversation_id' => $c->id, 'tool' => $tool, 'args' => $args, 'status' => 'pending']);

            return 'Permintaan sudah dicatat dan menunggu persetujuan petugas. Beri tahu pelanggan bahwa tim akan mengonfirmasi sebentar lagi.';
        }
        try {
            $result = self::perform($tool, $args, $c);
            $status = 'done';
        } catch (\Throwable $e) {
            report($e);
            $result = 'Gagal: '.$e->getMessage();
            $status = 'error';
        }
        if ($def[4]) {
            AiAction::create(['ai_run_id' => $run->id, 'ai_agent_id' => $agent->id, 'conversation_id' => $c->id, 'tool' => $tool, 'args' => $args, 'result' => Str::limit($result, 1000), 'status' => $status]);
        }

        return $result;
    }

    public static function perform(string $tool, array $a, Conversation $c): string
    {
        $contact = $c->contact;

        return match ($tool) {
            'cari_pengetahuan' => collect(Knowledge::search((string) ($a['pertanyaan'] ?? '')))->map(fn ($r) => "[{$r['title']}]\n{$r['content']}")->implode("\n\n---\n\n") ?: 'Tidak ada informasi yang cocok.',
            'cari_produk' => self::products((string) ($a['kata_kunci'] ?? '')),
            'cek_pesanan' => self::order($c, $a['nomor'] ?? null),
            'cek_jadwal' => self::slots($a),
            'simpan_data_kontak' => (function () use ($contact, $a) {
                Actions::setField($contact, (string) $a['kolom'], (string) $a['nilai']);

                return 'Tersimpan.';
            })(),
            'beri_label' => Actions::run('add_tag', (string) $a['label'], ['contact' => $contact, 'conversation' => $c]),
            'buat_pesanan' => self::createOrder($c, $a),
            'buat_booking' => self::createBooking($c, $a),
            'buat_deal' => 'Deal dicatat: '.Deals::create(['title' => $a['judul'], 'value' => (float) ($a['nilai'] ?? 0), 'contact_id' => $contact->id, 'conversation_id' => $c->id, 'source' => 'AI'])->title,
            'buat_tiket' => 'Tiket '.Tickets::create(['subject' => $a['judul'], 'description' => $a['keterangan'] ?? null, 'priority' => $a['prioritas'] ?? 'normal', 'contact_id' => $contact->id, 'conversation_id' => $c->id, 'source' => 'AI'])->number.' dibuat.',
            default => 'Alat tidak tersedia.',
        };
    }

    public static function products(string $q): string
    {
        $terms = array_slice(Knowledge::terms($q), 0, 5);
        $list = Product::where('is_active', true)->when($terms, fn ($x) => $x->where(function ($w) use ($terms) {
            foreach ($terms as $t) {
                $w->orWhere('name', 'like', "%{$t}%")->orWhere('category', 'like', "%{$t}%");
            }
        }))->limit(8)->get();

        return $list->map(fn ($p) => "{$p->name}: ".rupiah($p->price).', stok '.($p->stock === null ? 'tersedia' : $p->stock).($p->variants->where('is_active', true)->isNotEmpty() ? '. Variasi: '.$p->variants->where('is_active', true)->map(fn ($v) => $v->name.' '.rupiah($v->price).($v->stock === null ? '' : ' stok '.$v->stock))->implode('; ') : '').($p->description ? '. '.Str::limit($p->description, 150) : ''))->implode("\n") ?: 'Produk tidak ditemukan.';
    }

    public static function order(Conversation $c, ?string $number): string
    {
        $o = Order::where('contact_id', $c->contact_id)->when($number, fn ($q) => $q->where('number', trim($number)))->latest('id')->first();
        if (! $o) {
            return 'Pesanan tidak ditemukan atas nama pelanggan ini.';
        }

        return "Pesanan {$o->number}: ".Order::STATUSES[$o->status].', '.Order::PAYMENT[$o->payment_status].', total '.rupiah($o->total).($o->awb ? '. Resi '.strtoupper((string) $o->courier).' '.$o->awb : '').'. Rincian: '.$o->url();
    }

    private static function service(string $name): ?Service
    {
        return Service::where('is_active', true)->where('name', 'like', '%'.trim($name).'%')->first() ?? (Service::where('is_active', true)->count() === 1 ? Service::where('is_active', true)->first() : null);
    }

    private static function slots(array $a): string
    {
        $s = self::service((string) ($a['layanan'] ?? ''));
        if (! $s) {
            return 'Layanan tidak ditemukan. Layanan yang ada: '.Service::where('is_active', true)->pluck('name')->implode(', ');
        }
        $slots = Bookings::slots($s, (string) ($a['tanggal'] ?? ''));

        return $slots ? 'Waktu kosong '.$s->name.': '.implode(', ', array_slice($slots, 0, 16)) : 'Tidak ada waktu kosong di tanggal itu.';
    }

    private static function createOrder(Conversation $c, array $a): string
    {
        $items = [];
        foreach ($a['barang'] ?? [] as $b) {
            $p = Product::where('is_active', true)->where('name', $b['nama'])->first() ?? Product::where('is_active', true)->where('name', 'like', '%'.$b['nama'].'%')->first();
            if (! $p) {
                return 'Produk "'.$b['nama'].'" tidak ditemukan.';
            }
            $qty = max(1, (int) $b['jumlah']);
            $all = $p->variants->where('is_active', true);
            $v = $all->first(fn ($x) => mb_strtolower($x->name) === mb_strtolower(trim((string) ($b['variasi'] ?? ''))));
            if ($all->isNotEmpty() && ! $v) {
                return "Tanyakan variasi {$p->name}. Pilihannya: ".$all->pluck('name')->implode(', ').'.';
            }
            if (! ($v ?? $p)->inStock($qty)) {
                return "Stok {$p->name} tinggal ".($v ?? $p)->stock.'.';
            }
            $items[] = ['product_id' => $p->id, 'variant_id' => $v?->id, 'qty' => $qty];
        }
        if (! $items) {
            return 'Belum ada barang.';
        }
        $o = Orders::create($c->contact, $items, ['conversation_id' => $c->id, 'source' => $c->channel->type, 'ship_name' => $a['nama_penerima'] ?? $c->contact->name, 'ship_address' => $a['alamat'] ?? null, 'ship_phone' => $c->contact->phone]);

        return "Pesanan {$o->number} dibuat, total ".rupiah($o->total).' belum termasuk ongkir. Tautan bayar: '.$o->url();
    }

    private static function createBooking(Conversation $c, array $a): string
    {
        $s = self::service((string) ($a['layanan'] ?? ''));
        if (! $s) {
            return 'Layanan tidak ditemukan.';
        }
        $b = Bookings::create($s, (string) $a['waktu'], $c->contact, ['conversation_id' => $c->id]);

        return match (true) {
            ! $b => 'Waktu itu sudah penuh.',
            $b->status === 'pending' => 'Jadwal '.$s->name.' '.waktu($b->starts_at, 'l, j F Y H:i').' ditahan sampai uang muka '.rupiah($s->deposit).' dibayar di '.route('public.booking.show', $b->token),
            default => 'Booking '.$s->name.' tercatat untuk '.waktu($b->starts_at, 'l, j F Y H:i').'.',
        };
    }

    /** Setujui atau tolak tindakan yang menunggu. */
    public static function decide(AiAction $action, bool $approve): string
    {
        if ($action->status !== 'pending') {
            return 'Tindakan ini sudah diputuskan.';
        }
        if (! $approve) {
            $action->update(['status' => 'rejected', 'decided_by' => auth()->id()]);

            return 'Ditolak.';
        }
        $c = $action->conversation;
        try {
            $r = self::perform($action->tool, $action->args ?? [], $c);
            $action->update(['status' => 'done', 'result' => $r, 'decided_by' => auth()->id()]);
            if (in_array($action->tool, ['buat_pesanan', 'buat_booking'], true)) {
                \App\Omni\Outbound::send($c, ['body' => $r], ['sender_type' => 'ai']);
            }

            return $r;
        } catch (\Throwable $e) {
            report($e);
            $action->update(['status' => 'error', 'result' => $e->getMessage(), 'decided_by' => auth()->id()]);

            return 'Gagal: '.$e->getMessage();
        }
    }
}
