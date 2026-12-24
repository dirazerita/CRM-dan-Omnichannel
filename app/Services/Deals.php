<?php

namespace App\Services;

use App\Models\Deal;
use App\Models\DealStageHistory;
use App\Models\Pipeline;
use App\Models\Stage;
use App\Support\Tenant;
use Illuminate\Validation\ValidationException;

class Deals
{
    /** Kolom yang bisa diwajibkan sebelum masuk ke sebuah tahap. */
    public const REQUIRABLE = ['value' => 'Nilai deal', 'expected_close_at' => 'Perkiraan tanggal closing', 'contact_id' => 'Kontak', 'company_id' => 'Perusahaan', 'owner_id' => 'Pemilik', 'description' => 'Keterangan', 'items' => 'Produk'];

    public static function create(array $data): Deal
    {
        $stage = ! empty($data['stage_id']) ? Stage::findOrFail($data['stage_id']) : (Pipeline::when($data['pipeline_id'] ?? null, fn ($q, $id) => $q->where('id', $id))->orderBy('position')->first()?->stages->first());
        if (! $stage) {
            throw ValidationException::withMessages(['stage_id' => 'Buat pipeline dan tahapnya dulu.']);
        }
        $deal = Deal::create(array_merge($data, ['pipeline_id' => $stage->pipeline_id, 'stage_id' => $stage->id, 'stage_entered_at' => now(), 'owner_id' => $data['owner_id'] ?? auth()->id()]))->fresh();
        DealStageHistory::create(['deal_id' => $deal->id, 'to_stage_id' => $stage->id, 'user_id' => auth()->id()]);
        Timelines::add($deal->contact, 'deal', 'Deal baru: '.$deal->title, deal: $deal, url: route('deals.show', $deal));
        EventBus::fire('deal.created', ['deal' => $deal]);

        return $deal;
    }

    /** Pindah tahap, dengan pemeriksaan kolom wajib. */
    public static function move(Deal $deal, int $stageId, bool $force = false): Deal
    {
        $to = Stage::findOrFail($stageId);
        if ($to->id === $deal->stage_id && $deal->status === 'open') {
            return $deal;
        }
        if (! $force) {
            $missing = collect($to->required_fields ?? [])->filter(fn ($f) => $f === 'items' ? $deal->items()->doesntExist() : (empty($deal->{$f}) || ($f === 'value' && $deal->value <= 0)))->map(fn ($f) => self::REQUIRABLE[$f] ?? $f);
            if ($missing->isNotEmpty()) {
                throw ValidationException::withMessages(['stage_id' => 'Lengkapi dulu sebelum pindah ke '.$to->name.': '.$missing->implode(', ')]);
            }
        }
        $from = $deal->stage;
        DealStageHistory::create(['deal_id' => $deal->id, 'from_stage_id' => $deal->stage_id, 'to_stage_id' => $to->id, 'user_id' => auth()->id(), 'seconds' => $deal->stage_entered_at ? (int) $deal->stage_entered_at->diffInSeconds(now()) : 0]);
        $deal->update(['stage_id' => $to->id, 'pipeline_id' => $to->pipeline_id, 'stage_entered_at' => now(), 'status' => 'open', 'closed_at' => null, 'lost_reason' => null]);
        $deal->setRelation('stage', $to);
        Timelines::add($deal->contact, 'deal', "Deal {$deal->title}: {$from?->name} ke {$to->name}", deal: $deal);
        EventBus::fire('deal.stage_changed', ['deal' => $deal]);

        return $deal;
    }

    public static function close(Deal $deal, bool $won, ?string $reason = null): void
    {
        $deal->update(['status' => $won ? 'won' : 'lost', 'closed_at' => now(), 'lost_reason' => $won ? null : $reason]);
        Timelines::add($deal->contact, 'deal', 'Deal '.$deal->title.($won ? ' menang, nilai '.rupiah($deal->value) : ' kalah'.($reason ? ': '.$reason : '')), deal: $deal);
        if ($won && $deal->contact) {
            Attribution::record($deal->contact, 'Purchase', $deal->value);
        }
        EventBus::fire($won ? 'deal.won' : 'deal.lost', ['deal' => $deal]);
    }

    /** Bagi nilai deal ke orang yang berhak. Tanpa pembagian, semuanya milik pemilik deal. @return array<int,float> user_id => porsi 0 sampai 1 */
    public static function shares(Deal $deal): array
    {
        $s = $deal->splits;

        return $s->isNotEmpty() ? $s->mapWithKeys(fn ($x) => [$x->user_id => $x->percent / 100])->all() : ($deal->owner_id ? [$deal->owner_id => 1.0] : []);
    }

    public static function split(Deal $deal, array $rows): void
    {
        $rows = collect($rows)->filter(fn ($x) => ! empty($x['user_id']) && (float) ($x['percent'] ?? 0) > 0)->unique('user_id');
        if ($rows->isNotEmpty() && abs($rows->sum(fn ($x) => (float) $x['percent']) - 100) > 0.01) {
            throw ValidationException::withMessages(['splits' => 'Jumlah pembagian harus 100 persen. Sekarang '.angka($rows->sum(fn ($x) => (float) $x['percent']), 1).' persen.']);
        }
        $deal->splits()->delete();
        $deal->splits()->createMany($rows->map(fn ($x) => ['workspace_id' => $deal->workspace_id, 'user_id' => $x['user_id'], 'percent' => $x['percent']])->values()->all());
    }

    /** Peluang menang: dari riwayat bila sudah cukup, kalau belum dari peluang tahap dan aktivitasnya. */
    public static function winChance(Deal $deal): int
    {
        if ($deal->status !== 'open') {
            return $deal->status === 'won' ? 100 : 0;
        }
        if (($c = WinModel::explain($deal)['chance']) !== null) {
            return $c;
        }
        $p = $deal->stage?->probability ?? 10;
        if ($deal->isRotting()) {
            $p -= 15;
        }
        if ($deal->contact?->last_inbound_at?->gt(now()->subDays(3))) {
            $p += 10;
        }
        if ($deal->expected_close_at?->isPast()) {
            $p -= 10;
        }
        if ($deal->tasks()->whereNull('done_at')->exists()) {
            $p += 5;
        }

        return max(1, min(99, (int) $p));
    }

    public static function lostReasons(): array
    {
        return array_values(array_filter(array_map('trim', explode("\n", (string) Tenant::setting('sales.lost_reasons', "Harga terlalu tinggi\nPilih pesaing\nTidak ada kabar\nBelum butuh\nAnggaran belum ada")))));
    }
}
