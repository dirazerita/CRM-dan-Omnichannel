<?php

namespace App\Services;

use App\Models\AiRun;
use App\Models\Call;
use App\Models\Channel;
use App\Models\Contact;
use App\Models\Conversation;
use App\Models\ConversionEvent;
use App\Models\CustomReport;
use App\Models\Deal;
use App\Models\Message;
use App\Models\Order;
use App\Models\SurveyResponse;
use App\Models\Ticket;
use App\Models\User;
use App\Support\Tenant;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Mail;

/** Perhitungan laporan. Pengelompokan tanggal dilakukan di PHP agar sama di MySQL dan SQLite. */
class Reports
{
    /** @return array{0:Carbon,1:Carbon} batas waktu UTC dari pilihan rentang */
    public static function range(?string $key, ?string $from = null, ?string $to = null): array
    {
        $now = now(tz());
        [$a, $b] = match ($key) {
            'today' => [$now->copy()->startOfDay(), $now->copy()->endOfDay()],
            '30d' => [$now->copy()->subDays(29)->startOfDay(), $now->copy()->endOfDay()],
            '90d' => [$now->copy()->subDays(89)->startOfDay(), $now->copy()->endOfDay()],
            'month' => [$now->copy()->startOfMonth(), $now->copy()->endOfMonth()],
            'custom' => [Carbon::parse($from ?: 'now', tz())->startOfDay(), Carbon::parse($to ?: 'now', tz())->endOfDay()],
            default => [$now->copy()->subDays(6)->startOfDay(), $now->copy()->endOfDay()],
        };

        return [$a->utc(), $b->utc()];
    }

    /** Deret harian lengkap, hari tanpa data bernilai nol. */
    public static function daily(Collection $dates, Carbon $a, Carbon $b, ?callable $sum = null): array
    {
        $days = [];
        for ($d = $a->copy()->timezone(tz())->startOfDay(); $d->lte($b->copy()->timezone(tz())); $d->addDay()) {
            $days[$d->format('Y-m-d')] = 0;
        }
        foreach ($dates as $x) {
            $k = Carbon::parse($sum ? $x['at'] : $x)->timezone(tz())->format('Y-m-d');
            if (isset($days[$k])) {
                $days[$k] += $sum ? $sum($x) : 1;
            }
        }

        return ['labels' => array_map(fn ($d) => Carbon::parse($d)->locale('id')->translatedFormat('j M'), array_keys($days)), 'data' => array_values($days)];
    }

    public static function inbox(Carbon $a, Carbon $b, ?int $channel = null): array
    {
        // Percakapan yang hanya berisi pesan otomatis tidak dihitung.
        $q = fn () => Conversation::whereNotNull('last_inbound_at')->whereBetween('created_at', [$a, $b])->when($channel, fn ($x) => $x->where('channel_id', $channel));
        $m = fn () => Message::whereBetween('created_at', [$a, $b])->when($channel, fn ($x) => $x->where('channel_id', $channel));
        $first = $q()->whereNotNull('first_response_seconds')->pluck('first_response_seconds')->sort()->values();
        $resolved = $q()->whereNotNull('resolved_at')->get(['created_at', 'resolved_at', 'resolved_by_ai']);
        $heat = array_fill(1, 7, array_fill(0, 24, 0));
        foreach ($m()->where('direction', 'in')->pluck('created_at') as $t) {
            $l = Carbon::parse($t)->timezone(tz());
            $heat[$l->dayOfWeekIso][$l->hour]++;
        }

        return [
            'total' => $q()->count(), 'resolved' => $resolved->count(), 'open' => Conversation::where('status', 'open')->count(), 'unassigned' => Conversation::where('status', 'open')->whereNull('assignee_id')->count(),
            'in' => $m()->where('direction', 'in')->count(), 'out' => $m()->where('direction', 'out')->count(), 'breached' => $q()->where('sla_breached', true)->count(), 'reopened' => $q()->where('reopen_count', '>', 0)->count(),
            'first_median' => $first->isEmpty() ? null : $first[(int) floor(($first->count() - 1) / 2)], 'first_avg' => $first->avg(),
            'resolve_avg' => $resolved->isEmpty() ? null : $resolved->avg(fn ($c) => $c->created_at->diffInSeconds($c->resolved_at)),
            'by_ai' => $resolved->where('resolved_by_ai', true)->count(),
            'daily' => self::daily($q()->pluck('created_at'), $a, $b), 'daily_resolved' => self::daily($resolved->pluck('resolved_at'), $a, $b),
            'channels' => self::named($q()->selectRaw('channel_id, count(*) n')->groupBy('channel_id')->pluck('n', 'channel_id'), Channel::pluck('name', 'id')),
            'categories' => $q()->whereNotNull('closing_category')->selectRaw('closing_category, count(*) n')->groupBy('closing_category')->orderByDesc('n')->limit(10)->pluck('n', 'closing_category')->all(),
            'sentiment' => $q()->whereNotNull('sentiment')->selectRaw('sentiment, count(*) n')->groupBy('sentiment')->pluck('n', 'sentiment')->all(),
            'heat' => $heat,
        ];
    }

    private static function named(Collection $n, Collection $names): array
    {
        return $n->mapWithKeys(fn ($v, $k) => [$names[$k] ?? 'Terhapus' => $v])->sortDesc()->all();
    }

    public static function agents(Carbon $a, Carbon $b): Collection
    {
        $users = Tenant::get()->activeUsers()->get();
        $sent = Message::whereBetween('created_at', [$a, $b])->where('direction', 'out')->where('sender_type', 'user')->selectRaw('user_id, count(*) n')->groupBy('user_id')->pluck('n', 'user_id');
        $conv = Conversation::whereBetween('created_at', [$a, $b])->whereNotNull('assignee_id')->get(['assignee_id', 'status', 'first_response_seconds', 'sla_breached'])->groupBy('assignee_id');
        $csat = SurveyResponse::whereBetween('answered_at', [$a, $b])->whereHas('survey', fn ($q) => $q->where('type', 'csat'))->whereNotNull('user_id')->get()->groupBy('user_id');
        $qa = \App\Models\QaReview::whereBetween('created_at', [$a, $b])->selectRaw('user_id, avg(total) n')->groupBy('user_id')->pluck('n', 'user_id');
        $won = Deal::whereBetween('closed_at', [$a, $b])->where('status', 'won')->selectRaw('owner_id, sum(value) n, count(*) c')->groupBy('owner_id')->get()->keyBy('owner_id');

        return $users->map(function (User $u) use ($sent, $conv, $csat, $qa, $won) {
            $c = $conv[$u->id] ?? collect();

            return ['user' => $u, 'messages' => (int) ($sent[$u->id] ?? 0), 'conversations' => $c->count(), 'resolved' => $c->where('status', 'resolved')->count(), 'first' => $c->whereNotNull('first_response_seconds')->avg('first_response_seconds'),
                'breached' => $c->where('sla_breached', true)->count(), 'csat' => isset($csat[$u->id]) ? round($csat[$u->id]->avg('score'), 1) : null, 'qa' => isset($qa[$u->id]) ? (int) $qa[$u->id] : null,
                'won' => (float) ($won[$u->id]->n ?? 0), 'won_count' => (int) ($won[$u->id]->c ?? 0)];
        })->sortByDesc('messages')->values();
    }

    public static function sales(Carbon $a, Carbon $b, ?int $pipeline = null): array
    {
        $q = fn () => Deal::query()->when($pipeline, fn ($x) => $x->where('pipeline_id', $pipeline));
        $closed = $q()->whereBetween('closed_at', [$a, $b])->with('contact')->get();
        $won = $closed->where('status', 'won');
        $lost = $closed->where('status', 'lost');
        $open = $q()->where('status', 'open')->with('stage')->get();
        $months = [];
        for ($i = 0; $i < 4; $i++) {
            $m = now(tz())->startOfMonth()->addMonths($i);
            $in = $open->filter(fn ($d) => $d->expected_close_at?->format('Y-m') === $m->format('Y-m'));
            $months[$m->locale('id')->translatedFormat('M Y')] = ['total' => $in->sum('value'), 'weighted' => $in->sum(fn ($d) => $d->weightedValue())];
        }

        return [
            'won' => $won->sum('value'), 'won_count' => $won->count(), 'lost_count' => $lost->count(), 'rate' => $closed->count() ? (int) round(100 * $won->count() / $closed->count()) : null,
            'open' => $open->sum('value'), 'open_count' => $open->count(), 'weighted' => $open->sum(fn ($d) => $d->weightedValue()), 'avg' => $won->avg('value'),
            'cycle' => $won->isEmpty() ? null : $won->avg(fn ($d) => $d->created_at->diffInDays($d->closed_at)), 'rotting' => $open->filter->isRotting()->count(),
            'lost_reasons' => $lost->groupBy(fn ($d) => $d->lost_reason ?: 'Tidak diisi')->map->count()->sortDesc()->all(),
            'sources' => $won->groupBy(fn ($d) => $d->source ?: ($d->contact?->source ?: 'Lainnya'))->map->sum('value')->sortDesc()->all(),
            'daily' => self::daily($won->map(fn ($d) => ['at' => $d->closed_at, 'v' => $d->value]), $a, $b, fn ($x) => $x['v']),
            'forecast' => $months,
        ];
    }

    /** Komisi per orang dari deal menang, memakai pembagian kredit. */
    public static function commission(Carbon $a, Carbon $b): array
    {
        $rates = \App\Models\Target::whereNotNull('user_id')->where('commission_rate', '>', 0)->where('metric', 'won_value')->get()->keyBy(fn ($t) => $t->user_id.'|'.$t->period);
        $base = (float) Tenant::setting('sales.commission_rate', 0);
        $out = [];
        foreach (Deal::where('status', 'won')->whereBetween('closed_at', [$a, $b])->with('splits')->orderBy('closed_at')->get() as $d) {
            foreach (Deals::shares($d) as $u => $share) {
                $rate = (float) ($rates[$u.'|'.$d->closed_at->copy()->timezone(tz())->format('Y-m')]->commission_rate ?? $base);
                $credit = $d->value * $share;
                $out[$u][] = ['id' => $d->id, 'title' => $d->title, 'at' => $d->closed_at, 'value' => $d->value, 'share' => $share, 'credit' => $credit, 'rate' => $rate, 'commission' => round($credit * $rate / 100)];
            }
        }
        $people = User::whereIn('id', array_keys($out))->get()->keyBy('id');

        return collect($out)->filter(fn ($x, $u) => isset($people[$u]))->map(fn ($x, $u) => ['user' => $people[$u], 'rows' => $x, 'credit' => array_sum(array_column($x, 'credit')), 'commission' => array_sum(array_column($x, 'commission'))])->sortByDesc('commission')->values()->all();
    }

    public static function commerce(Carbon $a, Carbon $b): array
    {
        $paid = Order::whereBetween('paid_at', [$a, $b])->where('payment_status', 'paid')->with('items')->get();

        return [
            'revenue' => $paid->sum('total'), 'orders' => $paid->count(), 'avg' => $paid->avg('total'), 'unpaid' => Order::where('payment_status', 'unpaid')->where('status', '!=', 'cancelled')->count(),
            'daily' => self::daily($paid->map(fn ($o) => ['at' => $o->paid_at, 'v' => $o->total]), $a, $b, fn ($x) => $x['v']),
            'products' => $paid->flatMap->items->groupBy('name')->map(fn ($g) => ['qty' => $g->sum('qty'), 'total' => $g->sum(fn ($i) => $i->qty * $i->price)])->sortByDesc('total')->take(10)->all(),
            'sources' => $paid->groupBy('source')->map->sum('total')->sortDesc()->all(),
        ];
    }

    public static function ai(Carbon $a, Carbon $b): array
    {
        $r = AiRun::whereBetween('created_at', [$a, $b])->where('purpose', 'reply')->get();
        $done = $r->where('status', 'done')->count();

        return ['runs' => $r->count(), 'done' => $done, 'handoff' => $r->where('status', 'handoff')->count(), 'error' => $r->where('status', 'error')->count(), 'rate' => $r->count() ? (int) round(100 * $done / $r->count()) : null,
            'latency' => $r->avg('latency_ms'), 'tokens' => AiRun::whereBetween('created_at', [$a, $b])->sum('input_tokens') + AiRun::whereBetween('created_at', [$a, $b])->sum('output_tokens'), 'confidence' => $r->whereNotNull('confidence')->avg('confidence'),
            'daily' => self::daily($r->pluck('created_at'), $a, $b)];
    }

    public static function ads(Carbon $a, Carbon $b): Collection
    {
        $costs = \App\Models\AdCost::whereBetween('period', [$a->copy()->timezone(tz())->format('Y-m'), $b->copy()->timezone(tz())->format('Y-m')])->get()->groupBy('ad_id');

        return ConversionEvent::whereBetween('created_at', [$a, $b])->whereNotNull('ad_id')->with('contact')->get()->groupBy('ad_id')->map(function ($g, $ad) use ($costs) {
            $cost = (float) ($costs[$ad] ?? collect())->sum('cost');
            $rev = $g->where('event', 'Purchase')->sum('value');

            return ['ad' => $ad, 'name' => ($costs[$ad] ?? collect())->first()?->name ?? $g->first()->contact?->referral['headline'] ?? 'Iklan '.$ad, 'leads' => $g->where('event', 'Lead')->unique('contact_id')->count(), 'buyers' => $g->where('event', 'Purchase')->unique('contact_id')->count(), 'revenue' => $rev, 'cost' => $cost, 'roas' => $cost > 0 ? round($rev / $cost, 1) : null];
        })->sortByDesc('revenue')->values();
    }

    /** Sumber data laporan kustom: label, model, kolom tanggal, pengelompokan, ukuran. */
    public static function sources(): array
    {
        return [
            'contacts' => ['Kontak', Contact::class, 'created_at', ['source' => 'Sumber', 'city' => 'Kota', 'owner_id' => 'Pemilik', 'lifecycle_stage_id' => 'Tahap pelanggan'], ['count' => 'Jumlah', 'sum:orders_total' => 'Total belanja', 'avg:score' => 'Rata-rata skor']],
            'conversations' => ['Percakapan', Conversation::class, 'created_at', ['channel_id' => 'Kanal', 'assignee_id' => 'Petugas', 'status' => 'Status', 'priority' => 'Prioritas', 'sentiment' => 'Sentimen', 'closing_category' => 'Kategori penutupan'], ['count' => 'Jumlah', 'avg:first_response_seconds' => 'Rata-rata respons pertama (detik)']],
            'deals' => ['Deal', Deal::class, 'created_at', ['stage_id' => 'Tahap', 'owner_id' => 'Pemilik', 'source' => 'Sumber', 'status' => 'Status', 'lost_reason' => 'Alasan kalah'], ['count' => 'Jumlah', 'sum:value' => 'Total nilai', 'avg:value' => 'Rata-rata nilai']],
            'tickets' => ['Tiket', Ticket::class, 'created_at', ['category' => 'Kategori', 'status' => 'Status', 'priority' => 'Prioritas', 'assignee_id' => 'Petugas', 'source' => 'Asal'], ['count' => 'Jumlah', 'sum:minutes_spent' => 'Total menit kerja']],
            'orders' => ['Pesanan', Order::class, 'created_at', ['status' => 'Status', 'payment_status' => 'Pembayaran', 'source' => 'Asal', 'courier' => 'Kurir'], ['count' => 'Jumlah', 'sum:total' => 'Total nilai', 'avg:total' => 'Rata-rata nilai']],
            'calls' => ['Panggilan', Call::class, 'created_at', ['user_id' => 'Petugas', 'direction' => 'Arah', 'status' => 'Status', 'outcome' => 'Hasil'], ['count' => 'Jumlah', 'sum:duration' => 'Total detik']],
        ];
    }

    /** Nama yang bisa dibaca untuk nilai kelompok. */
    public static function names(string $group, string $class, Collection $keys): Collection
    {
        return match ($group) {
            'owner_id', 'assignee_id', 'user_id' => Tenant::get()->users()->pluck('name', 'users.id'),
            'channel_id' => Channel::pluck('name', 'id'), 'stage_id' => \App\Models\Stage::pluck('name', 'id'), 'lifecycle_stage_id' => \App\Models\LifecycleStage::pluck('name', 'id'),
            'status' => collect($class === Conversation::class ? Conversation::STATUSES : ($class === Ticket::class ? Ticket::STATUSES : ($class === Order::class ? Order::STATUSES : ($class === Call::class ? Call::STATUSES : ['open' => 'Terbuka', 'won' => 'Menang', 'lost' => 'Kalah'])))),
            'priority' => collect(Conversation::PRIORITIES), 'source' => $keys->mapWithKeys(fn ($k) => [$k => $k ? sumber($k) : 'Tidak diisi']), 'payment_status' => collect(Order::PAYMENT), default => collect(),
        };
    }

    /** @return list<array{label:string,value:float}> */
    public static function custom(array $cfg): array
    {
        $src = self::sources()[$cfg['source'] ?? ''] ?? null;
        if (! $src || ! isset($src[3][$cfg['group'] ?? '']) || ! isset($src[4][$cfg['metric'] ?? ''])) {
            return [];
        }
        [, $class, $date] = $src;
        [$a, $b] = self::range($cfg['range'] ?? '30d');
        [$fn, $col] = array_pad(explode(':', $cfg['metric']), 2, null);
        $group = $cfg['group'];
        $expr = $fn === 'count' ? 'count(*)' : "{$fn}({$col})";
        $rows = $class::query()->whereBetween($date, [$a, $b])->selectRaw("{$group} as g, {$expr} as v")->groupBy($group)->pluck('v', 'g');
        $names = self::names($group, $class, $rows->keys());

        return $rows->map(fn ($v, $g) => ['label' => (string) ($names[$g] ?? ($g === '' || $g === null ? 'Tidak diisi' : $g)), 'value' => round((float) $v, 1)])->sortByDesc('value')->take(20)->values()->all();
    }

    public static function mail(CustomReport $r): void
    {
        $rows = self::custom($r->config);
        $body = $r->name.' - '.Tenant::get()->name."\n\n".collect($rows)->map(fn ($x) => $x['label'].': '.angka($x['value'], fmod($x['value'], 1) ? 1 : 0))->implode("\n");
        $to = collect(explode(',', $r->email_to))->map(fn ($e) => trim($e))->filter(fn ($e) => filter_var($e, FILTER_VALIDATE_EMAIL))->all();
        if ($to) {
            Mail::raw($body, fn ($m) => $m->to($to)->subject('Laporan: '.$r->name));
        }
    }
}
