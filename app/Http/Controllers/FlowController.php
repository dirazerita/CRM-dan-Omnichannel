<?php

namespace App\Http\Controllers;

use App\Models\Channel;
use App\Models\Flow;
use App\Models\FlowVersion;
use App\Models\Product;
use App\Services\FlowEngine;
use App\Support\Meta;
use Illuminate\Http\Request;

class FlowController extends Controller
{
    public const TRIGGERS = ['keyword' => 'Pelanggan mengetik kata kunci', 'new' => 'Percakapan baru', 'closed' => 'Percakapan baru di luar jam kerja', 'ad' => 'Chat dari iklan', 'manual' => 'Hanya dari otomasi, alur lain, atau petugas'];

    public function index()
    {
        return view('flows.index', ['rows' => Flow::with('channel')->orderByDesc('is_active')->orderBy('name')->get(), 'channels' => Channel::pluck('name', 'id')]);
    }

    private function rules(): array
    {
        return ['name' => 'required|string|max:190', 'trigger' => 'required|in:'.implode(',', array_keys(self::TRIGGERS)), 'keywords' => 'nullable|required_if:trigger,keyword|string|max:500', 'channel_id' => ['nullable', $this->own('channels')]];
    }

    public function store(Request $r)
    {
        $d = $r->validate($this->rules() + ['template' => 'nullable|in:kosong,menu,lead'], ['keywords.required_if' => 'Isi kata kuncinya.']);
        $f = Flow::create(collect($d)->except('template')->all() + ['draft' => self::starter($d['template'] ?? 'kosong')]);

        return redirect()->route('flows.edit', $f);
    }

    private static function starter(string $t): array
    {
        $n = fn ($id, $type, $x, $y, $data = []) => ['id' => $id, 'type' => $type, 'x' => $x, 'y' => $y, 'data' => $data];
        $e = fn ($from, $port, $to) => ['from' => $from, 'port' => $port, 'to' => $to];

        return match ($t) {
            'menu' => ['nodes' => [$n('n1', 'start', 40, 160), $n('n2', 'buttons', 320, 120, ['text' => 'Halo {{nama_depan}}, ada yang bisa kami bantu?', 'options' => ['Lihat produk', 'Tanya CS']]), $n('n3', 'products', 640, 40, ['text' => 'Ini produk kami:']), $n('n4', 'handoff', 640, 260, ['text' => 'Baik, saya sambungkan ke tim kami.'])], 'edges' => [$e('n1', 'out', 'n2'), $e('n2', 'opt0', 'n3'), $e('n2', 'opt1', 'n4')]],
            'lead' => ['nodes' => [$n('n1', 'start', 40, 160), $n('n2', 'question', 320, 140, ['text' => 'Boleh tahu nama lengkapnya?', 'save_to' => 'nama']), $n('n3', 'question', 640, 140, ['text' => 'Apa kebutuhan yang dicari?', 'save_to' => 'kebutuhan']), $n('n4', 'action', 960, 140, ['action' => 'create_deal', 'value' => 'Lead {{nama}}']), $n('n5', 'handoff', 1280, 140, ['text' => 'Terima kasih. Tim kami segera melanjutkan.'])], 'edges' => [$e('n1', 'out', 'n2'), $e('n2', 'out', 'n3'), $e('n3', 'out', 'n4'), $e('n4', 'out', 'n5')]],
            default => ['nodes' => [$n('n1', 'start', 40, 160)], 'edges' => []],
        };
    }

    public function edit(Flow $flow)
    {
        $meta = Meta::automation();

        return view('flows.edit', ['f' => $flow, 'cfg' => ['graph' => $flow->draft ?? self::starter('kosong'), 'types' => FlowEngine::NODES, 'meta' => $meta, 'stats' => $flow->stats()->pluck('entered', 'node_id'), 'issues' => FlowEngine::lint($flow->draft ?? []), 'save' => route('flows.update', $flow), 'publish' => route('flows.publish', $flow), 'categories' => Product::whereNotNull('category')->distinct()->pluck('category')], 'channels' => Channel::pluck('name', 'id'), 'versions' => $flow->versions()->with('user')->latest('version')->limit(15)->get(), 'changed' => $flow->draft != $flow->graph]);
    }

    /** Rapikan kiriman kanvas: hanya simpul yang dikenal dan sambungan yang kedua ujungnya ada. */
    private function graph(array $g): array
    {
        $nodes = collect($g['nodes'] ?? [])->filter(fn ($n) => is_array($n) && isset(FlowEngine::NODES[$n['type'] ?? '']) && is_string($n['id'] ?? null) && strlen($n['id']) <= 40)->take(200)
            ->map(fn ($n) => ['id' => $n['id'], 'type' => $n['type'], 'x' => (int) ($n['x'] ?? 0), 'y' => (int) ($n['y'] ?? 0), 'data' => is_array($n['data'] ?? null) ? $n['data'] : []])->values();
        $ids = $nodes->pluck('id')->flip();
        $edges = collect($g['edges'] ?? [])->filter(fn ($e) => is_array($e) && isset($ids[$e['from'] ?? ''], $ids[$e['to'] ?? '']) && preg_match('/^(out|yes|no|else|opt\d{1,2})$/', $e['port'] ?? 'out'))->map(fn ($e) => ['from' => $e['from'], 'port' => $e['port'] ?? 'out', 'to' => $e['to']])->unique(fn ($e) => $e['from'].'|'.$e['port'])->values();

        return ['nodes' => $nodes->all(), 'edges' => $edges->all()];
    }

    public function update(Request $r, Flow $flow)
    {
        if ($r->has('graph')) {
            $r->validate(['graph' => 'required|array']);
            abort_if(strlen(json_encode($r->input('graph'))) > 500000, 422, 'Alur terlalu besar. Pecah menjadi beberapa alur.');
            $flow->update(['draft' => $this->graph($r->input('graph'))]);

            return response()->json(['ok' => true, 'issues' => FlowEngine::lint($flow->draft)]);
        }
        $flow->update($r->validate($this->rules()));

        return $this->done('Pengaturan alur disimpan');
    }

    public function publish(Request $r, Flow $flow)
    {
        $bad = collect(FlowEngine::lint($flow->draft ?? []))->where('level', 'error');
        abort_if($bad->isNotEmpty(), 422, $bad->first()['text'] ?? 'Alur belum bisa diterbitkan.');
        $flow->update(['graph' => $flow->draft, 'version' => $flow->version + 1, 'is_active' => true]);
        $flow->versions()->create(['version' => $flow->version, 'graph' => $flow->graph, 'user_id' => $r->user()->id]);

        return $this->done('Alur versi '.$flow->version.' sudah berjalan');
    }

    public function restore(Flow $flow, FlowVersion $version)
    {
        abort_unless($version->flow_id === $flow->id, 404);
        $flow->update(['draft' => $version->graph]);

        return redirect()->route('flows.edit', $flow)->with('ok', 'Draf dikembalikan ke versi '.$version->version.'. Terbitkan bila sudah sesuai.');
    }

    public function toggle(Flow $flow)
    {
        abort_if(! $flow->is_active && ! $flow->graph, 422, 'Terbitkan alurnya dulu.');
        $flow->update(['is_active' => ! $flow->is_active]);

        return $this->done($flow->is_active ? 'Alur dinyalakan' : 'Alur dimatikan');
    }

    public function destroy(Flow $flow)
    {
        $flow->delete();

        return redirect()->route('flows.index')->with('ok', 'Alur dihapus');
    }
}
