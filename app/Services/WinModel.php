<?php

namespace App\Services;

use App\Models\Deal;
use App\Support\Tenant;
use Illuminate\Support\Facades\Cache;

/**
 * Prediksi menang yang belajar dari deal yang sudah ditutup di bisnis ini (naive Bayes dengan perataan).
 * Sebelum ada cukup riwayat, dipakai peluang tahap yang diisi sendiri.
 */
class WinModel
{
    public const MIN = 20;

    private const LABELS = ['source' => 'Sumber', 'owner' => 'Pemilik', 'size' => 'Nilai deal', 'repeat' => 'Pelanggan', 'stage' => 'Tahap terjauh'];

    /** Ciri sebuah deal. Hanya memakai hal yang sudah diketahui sebelum deal ditutup. */
    private static function traits(Deal $d, array $size): array
    {
        $far = $d->history->pluck('to.probability')->push($d->status === 'open' ? $d->stage?->probability : null)->filter(fn ($x) => $x !== null)->max();

        return array_filter([
            'source' => $d->source ?: ($d->contact?->source ?: null), 'owner' => $d->owner?->name,
            'size' => $d->value > 0 ? ($d->value <= $size[0] ? 'kecil' : ($d->value <= $size[1] ? 'sedang' : 'besar')) : null,
            'repeat' => $d->is_repeat ? 'pernah beli' : 'baru',
            'stage' => $far === null ? null : ($far >= 70 ? 'dekat closing' : ($far >= 40 ? 'penawaran' : 'awal')),
        ], fn ($v) => $v !== null && $v !== '');
    }

    /** @return ?array{n:int,won:int,size:array,count:array,hit:?int} */
    public static function model(): ?array
    {
        return Cache::remember('win:'.Tenant::id(), 21600, function () {
            $rows = Deal::whereIn('status', ['won', 'lost'])->with('history.to', 'contact', 'owner', 'stage')->orderByDesc('closed_at')->limit(3000)->get()->reverse()->values();
            $won = $rows->where('status', 'won')->count();
            if ($rows->count() < self::MIN || $won < 4 || $rows->count() - $won < 4) {
                return ['n' => $rows->count(), 'won' => $won, 'size' => [0, 0], 'count' => [], 'hit' => null];
            }
            $v = $rows->pluck('value')->filter()->sort()->values();
            $size = [(float) ($v[(int) ($v->count() / 3)] ?? 0), (float) ($v[(int) ($v->count() * 2 / 3)] ?? 0)];
            $learn = function ($set) use ($size) {
                $c = [];
                foreach ($set as $d) {
                    foreach (self::traits($d, $size) as $k => $x) {
                        $c[$k][$x][$d->status === 'won' ? 1 : 0] = ($c[$k][$x][$d->status === 'won' ? 1 : 0] ?? 0) + 1;
                    }
                }

                return $c;
            };
            // Diuji pada seperlima deal terbaru yang tidak ikut dipelajari.
            $cut = (int) floor($rows->count() * 0.8);
            $old = $rows->take($cut);
            $m = ['n' => $old->count(), 'won' => $old->where('status', 'won')->count(), 'size' => $size, 'count' => $learn($old)];
            $test = $rows->slice($cut);
            $hit = $m['won'] && $m['won'] < $m['n'] ? $test->filter(fn ($d) => (self::score($m, self::traits($d, $size))[0] >= 0.5) === ($d->status === 'won'))->count() : null;

            return ['n' => $rows->count(), 'won' => $won, 'size' => $size, 'count' => $learn($rows), 'hit' => $hit === null ? null : (int) round(100 * $hit / max(1, $test->count()))];
        });
    }

    /** @return array{0:float,1:array<string,float>} peluang 0 sampai 1, dan dorongan tiap ciri */
    private static function score(array $m, array $traits): array
    {
        $won = $m['won'];
        $lost = $m['n'] - $won;
        $z = log(($won + 1) / ($lost + 1));
        $push = [];
        foreach ($traits as $k => $v) {
            $w = $m['count'][$k][$v][1] ?? 0;
            $l = $m['count'][$k][$v][0] ?? 0;
            if ($w + $l < 3) {
                continue;
            }
            // Ditahan supaya satu ciri dengan contoh sedikit tidak menguasai hasil.
            $push[$k] = max(-1.5, min(1.5, log((($w + 1) / ($won + 2)) / (($l + 1) / ($lost + 2))) * ($w + $l) / ($w + $l + 5)));
            $z += $push[$k];
        }

        return [1 / (1 + exp(-$z)), $push];
    }

    /** @return array{learned:bool,n:int,hit:?int,chance:?int,reasons:list<array{text:string,up:bool}>} */
    public static function explain(Deal $d): array
    {
        $m = self::model();
        if (! $m['count'] || $d->status !== 'open') {
            return ['learned' => false, 'n' => $m['n'], 'hit' => null, 'chance' => null, 'reasons' => []];
        }
        $d->loadMissing('history.to', 'contact', 'owner', 'stage');
        $t = self::traits($d, $m['size']);
        [$p, $push] = self::score($m, $t);
        uasort($push, fn ($a, $b) => abs($b) <=> abs($a));

        return ['learned' => true, 'n' => $m['n'], 'hit' => $m['hit'], 'chance' => max(1, min(99, (int) round(100 * $p))),
            'reasons' => collect($push)->filter(fn ($x) => abs($x) >= 0.1)->take(4)->map(fn ($x, $k) => ['text' => self::LABELS[$k].' '.($k === 'source' ? sumber($t[$k]) : $t[$k]), 'up' => $x > 0])->values()->all()];
    }
}
