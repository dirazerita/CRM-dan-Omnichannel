<?php

namespace App\Http\Controllers;

use App\Models\Channel;
use App\Models\Contact;
use App\Models\Conversation;
use App\Models\CustomReport;
use App\Models\Deal;
use App\Models\Order;
use App\Models\Pipeline;
use App\Models\Target;
use App\Models\Ticket;
use App\Services\Reports;
use App\Support\Audit;
use Illuminate\Http\Request;

class ReportController extends Controller
{
    public const TABS = ['inbox' => 'Percakapan', 'tim' => 'Tim', 'penjualan' => 'Penjualan', 'komisi' => 'Komisi', 'toko' => 'Toko', 'ai' => 'AI', 'iklan' => 'Iklan'];

    public const RANGES = ['today' => 'Hari ini', '7d' => '7 hari', '30d' => '30 hari', '90d' => '90 hari', 'month' => 'Bulan ini', 'custom' => 'Pilih tanggal'];

    private function range(Request $r, string $default = '30d'): array
    {
        $d = $r->validate(['rentang' => 'nullable|in:'.implode(',', array_keys(self::RANGES)), 'dari' => 'nullable|date', 'sampai' => 'nullable|date']);
        [$a, $b] = Reports::range($d['rentang'] ?? $default, $d['dari'] ?? null, $d['sampai'] ?? null);
        abort_if($a->gt($b), 422, 'Tanggal mulai harus sebelum tanggal selesai.');
        abort_if($a->diffInDays($b) > 370, 422, 'Rentang paling panjang satu tahun.');

        return [$a, $b];
    }

    public function index(Request $r, string $tab = 'inbox')
    {
        abort_unless(isset(self::TABS[$tab]), 404);
        [$a, $b] = $this->range($r);
        $data = match ($tab) {
            'inbox' => ['x' => Reports::inbox($a, $b, $r->integer('kanal') ?: null), 'channels' => Channel::pluck('name', 'id')], 'tim' => ['x' => Reports::agents($a, $b), 'targets' => $this->targets()],
            'komisi' => ['x' => Reports::commission($a, $b)],
            'penjualan' => ['x' => Reports::sales($a, $b, $r->integer('pipeline') ?: null), 'pipelines' => Pipeline::pluck('name', 'id')], 'toko' => ['x' => Reports::commerce($a, $b)], 'ai' => ['x' => Reports::ai($a, $b)], 'iklan' => ['x' => Reports::ads($a, $b)],
        };

        return view('reports.index', $data + ['tab' => $tab, 'a' => $a, 'b' => $b, 'range' => $r->query('rentang', '30d')]);
    }

    /** Target bulan ini beserta capaiannya. */
    private function targets()
    {
        $from = now(tz())->startOfMonth()->utc();

        return Target::with('user')->where('period', now(tz())->format('Y-m'))->get()->map(function ($t) use ($from) {
            $who = $t->user_id ? [$t->user_id] : ($t->team_id ? $t->team?->users()->pluck('users.id')->all() ?? [] : null);
            $deal = fn () => Deal::where('status', 'won')->where('closed_at', '>=', $from)->with('splits')->when($who !== null, fn ($q) => $q->where(fn ($w) => $w->whereIn('owner_id', $who)->orWhereHas('splits', fn ($s) => $s->whereIn('user_id', $who))))->get();
            $credit = fn ($x) => $who === null ? 1.0 : array_sum(array_intersect_key(\App\Services\Deals::shares($x), array_flip($who)));
            $order = fn () => Order::where('payment_status', 'paid')->where('paid_at', '>=', $from)->when($who !== null, fn ($q) => $q->whereIn('user_id', $who));
            $now = match ($t->metric) {
                'won_count' => $deal()->filter(fn ($x) => $credit($x) > 0)->count(), 'order_value' => $order()->sum('total'), default => $deal()->sum(fn ($x) => $x->value * $credit($x)),
            };

            return ['t' => $t, 'now' => (float) $now, 'pct' => $t->value > 0 ? min(999, (int) round(100 * $now / $t->value)) : 0];
        });
    }

    public function ask(Request $r)
    {
        $q = \App\Services\DataQuery::limit((string) $r->query('q'));
        $x = null;
        if ($q !== '') {
            try {
                $x = \App\Services\DataQuery::ask($q);
            } catch (\Throwable $e) {
                report($e);
                $x = ['answer' => ($s = \App\Services\DataQuery::parse($q)) ? \App\Services\DataQuery::run($s) : null, 'how' => 'gagal'];
            }
        }

        return view('reports.ask', ['q' => $q, 'x' => $x, 'ai' => \App\Ai\Llm::ready()]);
    }

    public function custom(Request $r)
    {
        $cfg = array_filter($r->only('source', 'group', 'metric', 'range', 'chart'));
        if ($id = $r->integer('id')) {
            $saved = CustomReport::findOrFail($id);
            $cfg += $saved->config;
        }
        $src = Reports::sources();
        $cfg += ['source' => 'conversations', 'range' => '30d', 'chart' => 'bar'];
        $s = $src[$cfg['source']] ?? $src['conversations'];
        if (! isset($s[3][$cfg['group'] ?? ''])) {
            $cfg['group'] = array_key_first($s[3]);
        }
        if (! isset($s[4][$cfg['metric'] ?? ''])) {
            $cfg['metric'] = 'count';
        }

        return view('reports.custom', ['src' => $src, 's' => $s, 'cfg' => $cfg, 'rows' => Reports::custom($cfg), 'saved' => CustomReport::orderBy('name')->get(), 'open' => $saved ?? null]);
    }

    public function saveCustom(Request $r)
    {
        $src = Reports::sources();
        $d = $r->validate(['id' => 'nullable|integer', 'name' => 'required|string|max:120', 'source' => 'required|in:'.implode(',', array_keys($src)), 'group' => 'required|string', 'metric' => 'required|string', 'range' => 'required|in:today,7d,30d,90d,month', 'chart' => 'required|in:bar,doughnut', 'email_to' => 'nullable|string|max:500', 'frequency' => 'nullable|in:daily,weekly,monthly']);
        abort_unless(isset($src[$d['source']][3][$d['group']], $src[$d['source']][4][$d['metric']]), 422);
        foreach (array_filter(array_map('trim', explode(',', (string) ($d['email_to'] ?? '')))) as $e) {
            abort_unless(filter_var($e, FILTER_VALIDATE_EMAIL), 422, $e.' bukan alamat email yang benar.');
        }
        $c = CustomReport::updateOrCreate(['id' => $d['id'] ?? null], ['name' => $d['name'], 'user_id' => $r->user()->id, 'config' => collect($d)->only('source', 'group', 'metric', 'range', 'chart')->all(), 'email_to' => $d['email_to'] ?? null, 'frequency' => $d['frequency'] ?? null]);

        return redirect()->route('reports.custom', ['id' => $c->id])->with('ok', 'Laporan disimpan');
    }

    public function deleteCustom(CustomReport $report)
    {
        $report->delete();

        return redirect()->route('reports.custom')->with('ok', 'Laporan dihapus');
    }

    public function export(Request $r, string $type)
    {
        abort_unless(izin('contacts.export'), 403, 'Peran Anda tidak boleh mengekspor data.');
        [$a, $b] = $this->range($r);
        $t = fn ($x) => $x ? waktu($x, 'Y-m-d H:i') : '';
        Audit::log('ekspor', null, 'Mengekspor data '.$type);
        [$head, $rows] = match ($type) {
            'percakapan' => [['ID', 'Pelanggan', 'Kanal', 'Status', 'Petugas', 'Prioritas', 'Sentimen', 'Kategori', 'Respons pertama (detik)', 'Dibuat', 'Selesai'], Conversation::with('contact', 'channel', 'assignee')->whereNotNull('last_inbound_at')->whereBetween('created_at', [$a, $b])->lazyById(300)->map(fn ($c) => [$c->id, $c->contact?->name, $c->channel?->name, $c->status, $c->assignee?->name, $c->priority, $c->sentiment, $c->closing_category, $c->first_response_seconds, $t($c->created_at), $t($c->resolved_at)])],
            'deal' => [['Judul', 'Pelanggan', 'Tahap', 'Status', 'Pemilik', 'Nilai', 'Sumber', 'Alasan kalah', 'Dibuat', 'Ditutup'], Deal::with('contact', 'stage', 'owner')->whereBetween('created_at', [$a, $b])->lazyById(300)->map(fn ($d) => [$d->title, $d->contact?->name, $d->stage?->name, $d->status, $d->owner?->name, $d->value, $d->source, $d->lost_reason, $t($d->created_at), $t($d->closed_at)])],
            'pesanan' => [['Nomor', 'Pelanggan', 'Status', 'Pembayaran', 'Asal', 'Subtotal', 'Potongan', 'Ongkir', 'Pajak', 'Total', 'Kurir', 'Resi', 'Dibuat', 'Dibayar'], Order::with('contact')->whereBetween('created_at', [$a, $b])->lazyById(300)->map(fn ($o) => [$o->number, $o->contact?->name, $o->status, $o->payment_status, $o->source, $o->subtotal, $o->discount, $o->shipping_cost, $o->tax, $o->total, $o->courier, $o->awb, $t($o->created_at), $t($o->paid_at)])],
            'tiket' => [['Nomor', 'Judul', 'Pelanggan', 'Kategori', 'Prioritas', 'Status', 'Petugas', 'Dibuat', 'Selesai', 'Menit kerja'], Ticket::with('contact', 'assignee')->whereBetween('created_at', [$a, $b])->lazyById(300)->map(fn ($x) => [$x->number, $x->subject, $x->contact?->name, $x->category, $x->priority, $x->status, $x->assignee?->name, $t($x->created_at), $t($x->resolved_at), $x->minutes_spent])],
            'tim' => [['Nama', 'Pesan dikirim', 'Percakapan', 'Selesai', 'Respons pertama (detik)', 'Lewat SLA', 'CSAT', 'Mutu', 'Deal menang', 'Nilai menang'], Reports::agents($a, $b)->map(fn ($x) => [$x['user']->name, $x['messages'], $x['conversations'], $x['resolved'], $x['first'] ? round($x['first']) : '', $x['breached'], $x['csat'], $x['qa'], $x['won_count'], $x['won']])],
            'komisi' => [['Nama', 'Deal', 'Tanggal', 'Nilai deal', 'Porsi (persen)', 'Kredit', 'Komisi (persen)', 'Komisi'], collect(Reports::commission($a, $b))->flatMap(fn ($x) => array_map(fn ($d) => [$x['user']->name, $d['title'], $t($d['at']), $d['value'], $d['share'] * 100, $d['credit'], $d['rate'], $d['commission']], $x['rows']))],
            default => abort(404),
        };

        return $this->csv($type, $head, $rows);
    }
}
