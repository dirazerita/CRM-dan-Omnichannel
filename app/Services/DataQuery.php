<?php

namespace App\Services;

use App\Ai\Llm;
use App\Models;
use App\Support\Tenant;
use Carbon\Carbon;
use Illuminate\Support\Str;

/**
 * Menjawab pertanyaan data dengan bahasa biasa. Model bahasa hanya memilih dari daftar ukuran yang tersedia;
 * angkanya selalu dihitung di sini, jadi AI tidak bisa mengarang angka atau menjalankan kueri sendiri.
 */
class DataQuery
{
    public const EXAMPLES = ['Berapa omzet bulan ini?', 'Kanal mana yang paling ramai minggu ini?', 'Penjualan per hari 30 hari terakhir', 'Kenapa deal kalah tahun ini?', 'Siapa yang menutup deal paling banyak bulan lalu?', 'Berapa kontak baru minggu lalu dibanding sebelumnya?'];

    /** kunci => [nama, model, kolom tanggal, kelompok, ukuran, syarat] */
    public static function sources(): array
    {
        $r = Reports::sources();

        return ['sales' => ['Penjualan lunas', Models\Order::class, 'paid_at', ['source' => 'Asal', 'user_id' => 'Petugas', 'courier' => 'Kurir'], ['sum:total' => 'Omzet', 'count' => 'Jumlah pesanan', 'avg:total' => 'Rata-rata belanja'], fn ($q) => $q->where('payment_status', 'paid')],
            'won' => ['Deal menang', Models\Deal::class, 'closed_at', ['owner_id' => 'Pemilik', 'source' => 'Sumber'], ['count' => 'Jumlah', 'sum:value' => 'Total nilai', 'avg:value' => 'Rata-rata nilai'], fn ($q) => $q->where('status', 'won')],
            'lost' => ['Deal kalah', Models\Deal::class, 'closed_at', ['lost_reason' => 'Alasan kalah', 'owner_id' => 'Pemilik', 'source' => 'Sumber'], ['count' => 'Jumlah', 'sum:value' => 'Total nilai'], fn ($q) => $q->where('status', 'lost')]] + $r;
    }

    /** @return array{0:Carbon,1:Carbon,2:string} */
    public static function period(string $key, ?string $from = null, ?string $to = null): array
    {
        $n = now(tz());
        [$a, $b, $l] = match (true) {
            $key === 'today' => [$n->copy(), $n->copy(), 'hari ini'], $key === 'yesterday' => [$n->copy()->subDay(), $n->copy()->subDay(), 'kemarin'],
            $key === 'week' => [$n->copy()->startOfWeek(), $n->copy(), 'minggu ini'], $key === 'last_week' => [$n->copy()->subWeek()->startOfWeek(), $n->copy()->subWeek()->endOfWeek(), 'minggu lalu'],
            $key === 'month' => [$n->copy()->startOfMonth(), $n->copy(), 'bulan ini'], $key === 'last_month' => [$n->copy()->subMonthNoOverflow()->startOfMonth(), $n->copy()->subMonthNoOverflow()->endOfMonth(), 'bulan lalu'],
            $key === 'year' => [$n->copy()->startOfYear(), $n->copy(), 'tahun ini'], $key === 'last_year' => [$n->copy()->subYear()->startOfYear(), $n->copy()->subYear()->endOfYear(), 'tahun lalu'],
            (bool) preg_match('/^(\d{1,3})d$/', $key, $m) => [$n->copy()->subDays(max(1, min(370, (int) $m[1])) - 1), $n->copy(), max(1, min(370, (int) $m[1])).' hari terakhir'],
            $key === 'custom' && $from && $to => [Carbon::parse($from, tz()), Carbon::parse($to, tz()), waktu(Carbon::parse($from, tz()), 'j M Y').' sampai '.waktu(Carbon::parse($to, tz()), 'j M Y')],
            default => [$n->copy()->subDays(29), $n->copy(), '30 hari terakhir'],
        };
        if ($a->gt($b)) {
            [$a, $b] = [$b, $a];
        }
        $a = $a->diffInDays($b) > 800 ? $b->copy()->subDays(800) : $a;

        return [$a->startOfDay()->utc(), $b->endOfDay()->utc(), $l];
    }

    /** @param array{source:string,metric:string,group?:string,period?:string,from?:?string,to?:?string,filter_by?:?string,filter_value?:?string,compare?:bool} $q */
    public static function run(array $q): ?array
    {
        $s = self::sources()[$q['source'] ?? ''] ?? null;
        if (! $s || ! isset($s[4][$q['metric'] ?? ''])) {
            return null;
        }
        [$name, $class, $date, $groups, $metrics] = $s;
        $group = $q['group'] ?? 'none';
        $group = isset($groups[$group]) || in_array($group, ['day', 'month'], true) ? $group : 'none';
        [$a, $b, $label] = self::period($q['period'] ?? '30d', $q['from'] ?? null, $q['to'] ?? null);
        [$fn, $col] = array_pad(explode(':', $q['metric']), 2, null);
        $base = fn ($x, $y) => $class::query()->whereBetween($date, [$x, $y])->when(isset($s[5]), $s[5] ?? null);
        $note = null;
        $by = $q['filter_by'] ?? '';
        $keys = null;
        if ($by && isset($groups[$by]) && filled($q['filter_value'] ?? '')) {
            $have = $base($a->copy()->subYears(2), $b)->distinct()->pluck($by);
            $names = Reports::names($by, $class, $have);
            $find = mb_strtolower(trim($q['filter_value']));
            $keys = $have->filter(fn ($k) => str_contains(mb_strtolower((string) ($names[$k] ?? $k)), $find) || mb_strtolower((string) $k) === $find)->values()->all();
            $note = $groups[$by].' '.$q['filter_value'];
        }
        $rows = fn ($x, $y) => $base($x, $y)->when($keys !== null, fn ($z) => $z->whereIn($by, $keys));
        $expr = $fn === 'count' ? 'count(*)' : "{$fn}({$col})";
        $value = fn ($x, $y) => (float) $rows($x, $y)->selectRaw("{$expr} as v")->value('v');
        $list = [];
        if (in_array($group, ['day', 'month'], true)) {
            // Tanggal dikelompokkan di PHP memakai zona waktu bisnis.
            $sum = $n = [];
            for ($d = $a->copy()->timezone(tz()); $d->lte($b); $group === 'day' ? $d->addDay() : $d->addMonthNoOverflow()->startOfMonth()) {
                $sum[$d->format($group === 'day' ? 'Y-m-d' : 'Y-m')] = 0;
            }
            foreach ($rows($a, $b)->toBase()->select(array_values(array_unique(array_filter([$date, $col]))))->orderBy($date)->cursor() as $x) {
                $k = Carbon::parse($x->{$date}, 'UTC')->timezone(tz())->format($group === 'day' ? 'Y-m-d' : 'Y-m');
                if (isset($sum[$k]) && ($fn === 'count' || $x->{$col} !== null)) {
                    $sum[$k] += $fn === 'count' ? 1 : (float) $x->{$col};
                    $n[$k] = ($n[$k] ?? 0) + 1;
                }
            }
            foreach ($sum as $k => $v) {
                $list[] = ['label' => Carbon::parse($k.($group === 'month' ? '-01' : ''))->locale('id')->translatedFormat($group === 'day' ? 'j M' : 'M Y'), 'value' => round($fn === 'avg' ? $v / max(1, $n[$k] ?? 0) : $v, 1)];
            }
        } elseif ($group !== 'none') {
            $v = $rows($a, $b)->selectRaw("{$group} as g, {$expr} as v")->groupBy($group)->pluck('v', 'g');
            $names = Reports::names($group, $class, $v->keys());
            $list = $v->map(fn ($x, $g) => ['label' => (string) ($names[$g] ?? ($g === '' || $g === null ? 'Tidak diisi' : $g)), 'value' => round((float) $x, 1)])->sortByDesc('value')->take(20)->values()->all();
        }
        $total = $value($a, $b);
        $prev = null;
        if (! empty($q['compare'])) {
            $len = $a->diffInSeconds($b);
            $prev = $value($a->copy()->subSeconds((int) $len + 1), $a->copy()->subSecond());
        }
        $money = str_contains((string) $col, 'total') || $col === 'value';
        $f = fn ($x) => $col === 'first_response_seconds' ? durasi($x) : ($money ? rupiah(round($x)) : angka($x, fmod($x, 1) ? 1 : 0));
        $text = $name.($note ? ' ('.$note.')' : '').', '.mb_strtolower($metrics[$q['metric']]).' '.$label.': '.$f($total).'.';
        if ($prev !== null) {
            $diff = $total - $prev;
            $text .= ' Periode sebelumnya '.$f($prev).($prev > 0 ? ', jadi '.($diff == 0 ? 'sama' : ($diff > 0 ? 'naik ' : 'turun ').angka(abs($diff) / $prev * 100, 0).'%') : '').'.';
        }
        if ($list && ! in_array($group, ['day', 'month'], true)) {
            $text .= ' Tertinggi '.$list[0]['label'].' dengan '.$f($list[0]['value']).'.';
        } elseif ($list && $total > 0 && $fn !== 'avg') {
            $top = collect($list)->sortByDesc('value')->first();
            $text .= ' Paling tinggi '.$top['label'].', '.$f($top['value']).'.';
        }

        return ['text' => $text, 'title' => $name.(['day' => ' per hari', 'month' => ' per bulan'][$group] ?? '').(isset($groups[$group]) ? ' menurut '.mb_strtolower($groups[$group]) : ''), 'rows' => $list, 'total' => $total, 'money' => $money, 'time' => in_array($group, ['day', 'month'], true), 'metric' => $metrics[$q['metric']], 'group' => $groups[$group] ?? 'Waktu', 'empty' => $keys === [], 'spec' => $q];
    }

    /** @return array{answer:?array,how:string} */
    public static function ask(string $question): array
    {
        if (Llm::ready()) {
            $src = collect(self::sources())->map(fn ($s, $k) => $k.' ('.$s[0].'): kelompok '.implode(', ', array_map(fn ($a, $b) => "$a=$b", array_keys($s[3]), $s[3])).'; ukuran '.implode(', ', array_map(fn ($a, $b) => "$a=$b", array_keys($s[4]), $s[4])))->implode("\n");
            $str = ['type' => 'string'];
            $r = Llm::chat("Anda menerjemahkan pertanyaan pemilik bisnis menjadi satu permintaan laporan. Jangan menjawab pertanyaannya. Hari ini ".now(tz())->format('Y-m-d').". Pilih hanya dari daftar ini:\n{$src}\nKelompok juga boleh: none, day, month. Periode: today, yesterday, week, last_week, month, last_month, year, last_year, custom, atau Nd untuk N hari terakhir misalnya 30d. Isi filter_by dan filter_value bila pertanyaan menyebut satu orang, kanal, atau sumber tertentu, kalau tidak kosongkan. compare true bila minta dibandingkan dengan periode sebelumnya. Bila pertanyaan tidak bisa dijawab dari daftar, isi can false.",
                [['role' => 'user', 'content' => $question]], schema: ['type' => 'object', 'properties' => ['can' => ['type' => 'boolean'], 'source' => $str, 'metric' => $str, 'group' => $str, 'period' => $str, 'from' => $str, 'to' => $str, 'filter_by' => $str, 'filter_value' => $str, 'compare' => ['type' => 'boolean']], 'required' => ['can', 'source', 'metric', 'group', 'period', 'from', 'to', 'filter_by', 'filter_value', 'compare'], 'additionalProperties' => false]);
            if ($j = $r['json']) {
                foreach (['from', 'to'] as $k) {
                    $j[$k] = preg_match('/^\d{4}-\d{2}-\d{2}$/', $j[$k]) && strtotime($j[$k]) ? $j[$k] : null;
                }

                return ['answer' => $j['can'] ? self::run($j) : null, 'how' => 'ai'];
            }
        }

        return ['answer' => ($s = self::parse($question)) ? self::run($s) : null, 'how' => 'kata'];
    }

    /** Pembaca sederhana tanpa AI: mengenali kata kunci yang umum. */
    public static function parse(string $q): ?array
    {
        $t = ' '.mb_strtolower(preg_replace('/[^\pL\pN\s]/u', ' ', $q)).' ';
        $has = fn (string $re) => (bool) preg_match('/\b(?:'.$re.')\b/u', $t);
        $src = match (true) {
            $has('kalah|gagal closing') => 'lost', $has('menang|closing|menutup deal|tutup deal') => 'won', $has('omzet|omset|penjualan|pendapatan|jualan|terjual') => 'sales', $has('deal|pipeline|prospek') => 'deals',
            $has('pesanan|order|orderan|belanja') => 'orders', $has('tiket|keluhan|komplain') => 'tickets', $has('telepon|panggilan|telpon') => 'calls',
            $has('kontak|pelanggan|lead|leads|customer') => 'contacts', $has('chat|percakapan|pesan|kanal|respons|membalas|balas') => 'conversations', default => null,
        };
        if (! $src) {
            return null;
        }
        $s = self::sources()[$src];
        $metric = array_key_first($s[4]);
        $pick = fn ($pre) => collect(array_keys($s[4]))->first(fn ($k) => str_starts_with($k, $pre));
        if ($has('rata rata|rerata')) {
            $metric = $pick('avg') ?? $metric;
        } elseif ($has('respons|membalas|balas') && $src === 'conversations') {
            $metric = 'avg:first_response_seconds';
        } elseif ($has('nilai|total nilai|rupiah|omzet|omset')) {
            $metric = $pick('sum') ?? $metric;
        } elseif ($has('berapa banyak|jumlah|berapa pesanan|berapa order')) {
            $metric = 'count';
        }
        $group = 'none';
        foreach (['per hari|harian|tiap hari|setiap hari' => 'day', 'per bulan|bulanan|tiap bulan|setiap bulan' => 'month'] as $re => $g) {
            $group = $has($re) ? $g : $group;
        }
        if ($group === 'none') {
            foreach (['siapa|petugas|agen|sales|per orang' => ['owner_id', 'assignee_id', 'user_id'], 'kanal|channel' => ['channel_id', 'source'], 'sumber|asal|dari mana' => ['source'], 'kenapa|mengapa|alasan' => ['lost_reason', 'category', 'closing_category'], 'kota' => ['city'], 'kategori' => ['category', 'closing_category'], 'tahap' => ['stage_id', 'lifecycle_stage_id'], 'status' => ['status'], 'kurir' => ['courier'], 'sentimen' => ['sentiment'], 'prioritas' => ['priority']] as $re => $cols) {
                if ($has($re) && ($c = collect($cols)->first(fn ($c) => isset($s[3][$c])))) {
                    $group = $c;
                    break;
                }
            }
        }
        $period = match (true) {
            (bool) preg_match('/(\d{1,3}) hari/u', $t, $m) => $m[1].'d', (bool) preg_match('/(\d{1,2}) minggu/u', $t, $m) => min(370, 7 * $m[1]).'d', (bool) preg_match('/(\d{1,2}) bulan/u', $t, $m) => min(370, 30 * $m[1]).'d',
            $has('kemarin') => 'yesterday', $has('hari ini') => 'today', $has('minggu lalu|pekan lalu') => 'last_week', $has('minggu ini|pekan ini|seminggu') => 'week',
            $has('bulan lalu|bulan kemarin') => 'last_month', $has('bulan ini') => 'month', $has('tahun lalu') => 'last_year', $has('tahun ini') => 'year', default => '30d',
        };

        return ['source' => $src, 'metric' => $metric, 'group' => $group, 'period' => $period, 'compare' => $has('dibanding|dibandingkan|banding|naik|turun|sebelumnya|perbandingan')];
    }

    public static function limit(string $q): string
    {
        return Str::limit(trim($q), 300, '');
    }
}
