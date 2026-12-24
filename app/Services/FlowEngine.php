<?php

namespace App\Services;

use App\Ai\AgentRunner;
use App\Models\AiAgent;
use App\Models\Conversation;
use App\Models\Flow;
use App\Models\FlowNodeStat;
use App\Models\Message;
use App\Models\PendingAction;
use App\Models\Product;
use App\Omni\Outbound;
use App\Support\BusinessHours;
use App\Support\Phone;
use App\Support\Template;
use Illuminate\Support\Str;

/** Menjalankan alur bot: simpul demi simpul, berhenti saat menunggu jawaban atau jeda. */
class FlowEngine
{
    public const NODES = [
        'start' => 'Mulai', 'message' => 'Kirim pesan', 'buttons' => 'Pilihan tombol', 'question' => 'Tanya dan simpan', 'products' => 'Tampilkan produk', 'condition' => 'Percabangan', 'hours' => 'Cek jam kerja',
        'split' => 'Uji A/B', 'action' => 'Jalankan aksi', 'http' => 'Panggil API', 'ai' => 'Jawab dengan AI', 'delay' => 'Tunggu', 'jump' => 'Pindah alur', 'handoff' => 'Serahkan ke manusia', 'end' => 'Selesai',
    ];

    public static function start(Conversation $c, Flow $flow, ?Message $m = null): void
    {
        $start = collect($flow->graph['nodes'] ?? [])->firstWhere('type', 'start');
        if (! $start) {
            return;
        }
        $flow->increment('started');
        self::run($c, $flow, $start['id'], ['pesan' => $m?->body ?? ''], 0);
    }

    private static function node(Flow $flow, ?string $id): ?array
    {
        return $id ? collect($flow->graph['nodes'] ?? [])->firstWhere('id', $id) : null;
    }

    private static function next(Flow $flow, string $id, string $port = 'out'): ?string
    {
        return collect($flow->graph['edges'] ?? [])->first(fn ($e) => $e['from'] === $id && ($e['port'] ?? 'out') === $port)['to'] ?? null;
    }

    private static function say(Conversation $c, array $data): void
    {
        Outbound::send($c, $data, ['sender_type' => 'bot']);
    }

    private static function run(Conversation $c, Flow $flow, ?string $id, array $vars, int $depth): void
    {
        for ($i = 0; $i < 40; $i++) {
            $node = self::node($flow, $id);
            if (! $node) {
                self::finish($c, $flow);

                return;
            }
            $stat = FlowNodeStat::firstOrCreate(['flow_id' => $flow->id, 'node_id' => $id]);
            $stat->increment('entered');
            $d = $node['data'] ?? [];
            $ctx = ['contact' => $c->contact, 'conversation' => $c, 'vars' => $vars, 'sender_type' => 'bot'];
            $text = Template::render($d['text'] ?? '', $ctx, $vars);
            $port = 'out';

            switch ($node['type']) {
                case 'message':
                    if ($text !== '') {
                        $url = trim($d['button_url'] ?? '');
                        self::say($c, ['body' => $text, 'payload' => $url !== '' ? ['url_button' => ['title' => $d['button_title'] ?? 'Buka', 'url' => Template::render($url, $ctx, $vars)]] : null]);
                    }
                    break;
                case 'buttons':
                    $opts = array_values(array_filter($d['options'] ?? [], fn ($o) => trim($o) !== ''));
                    self::say($c, ['type' => 'interactive', 'body' => $text ?: 'Silakan pilih', 'payload' => ['buttons' => array_map(fn ($o, $n) => ['id' => $id.':'.$n, 'title' => $o], $opts, array_keys($opts))]]);
                    self::wait($c, $flow, $id, $vars);

                    return;
                case 'question':
                    self::say($c, ['body' => $text]);
                    self::wait($c, $flow, $id, $vars);

                    return;
                case 'products':
                    $list = Product::where('is_active', true)->when($d['category'] ?? null, fn ($q, $v) => $q->where('category', $v))->orderBy('name')->limit(10)->get();
                    self::say($c, ['body' => ($text ?: 'Produk kami:')."\n".$list->map(fn ($p) => '- '.$p->name.' '.rupiah($p->price).($p->inStock() ? '' : ' (habis)'))->implode("\n"),
                        'payload' => ['url_button' => ['title' => 'Buka toko', 'url' => route('public.store', $c->workspace->slug)]]]);
                    break;
                case 'condition':
                    $port = Automation::check($d['field'] ?? 'message', $d['op'] ?? 'contains', $d['value'] ?? '', $ctx + ['message' => (object) ['body' => $vars['pesan'] ?? '']]) ? 'yes' : 'no';
                    break;
                case 'hours':
                    $port = BusinessHours::isOpen() ? 'yes' : 'no';
                    break;
                case 'split':
                    $port = random_int(1, 100) <= (int) ($d['percent'] ?? 50) ? 'yes' : 'no';
                    break;
                case 'action':
                    Actions::run($d['action'] ?? '', $d['value'] ?? null, $ctx);
                    $c->refresh();
                    if ($c->assignee_id || $c->status === 'resolved') {
                        $c->update(['bot_state' => null]);

                        return;
                    }
                    break;
                case 'http':
                    $port = self::http($d, $ctx, $vars) ? 'yes' : 'no';
                    break;
                case 'ai':
                    $agent = AiAgent::find($d['agent_id'] ?? null) ?? $c->channel->aiAgent;
                    $last = $c->messages()->where('direction', 'in')->latest('id')->first();
                    if ($agent && $last) {
                        $c->update(['bot_active' => true, 'bot_state' => ['flow' => $flow->id, 'node' => $id, 'vars' => $vars, 'ai' => $agent->id]]);
                        AgentRunner::reply($c, $last, $agent);
                        $c->refresh();
                        if (! $c->bot_active || $c->assignee_id) {
                            $c->update(['bot_state' => null]);
                        }

                        return;
                    }
                    break;
                case 'delay':
                    $c->update(['bot_state' => ['flow' => $flow->id, 'node' => $id, 'vars' => $vars, 'delayed' => true]]);
                    PendingAction::create(['kind' => 'flow', 'run_at' => now()->addMinutes(max(1, (int) ($d['minutes'] ?? 1))), 'payload' => ['conversation' => $c->id, 'flow' => $flow->id, 'node' => self::next($flow, $id), 'vars' => $vars, 'at_node' => $id]]);

                    return;
                case 'jump':
                    $other = Flow::find($d['flow_id'] ?? null);
                    if ($other?->graph && $depth < 5) {
                        $start = collect($other->graph['nodes'])->firstWhere('type', 'start');
                        $other->increment('started');
                        self::run($c, $other, $start['id'] ?? null, $vars, $depth + 1);

                        return;
                    }
                    break;
                case 'handoff':
                    if ($text !== '') {
                        self::say($c, ['body' => $text]);
                    }
                    $flow->increment('finished');
                    BotDispatcher::handoff($c->fresh(['channel', 'contact', 'identity']), 'permintaan dari alur '.$flow->name, self::summary($vars));

                    return;
                case 'end':
                    if ($text !== '') {
                        self::say($c, ['body' => $text]);
                    }
                    self::finish($c, $flow);

                    return;
            }
            $id = self::next($flow, $id, $port);
        }
        self::finish($c, $flow);
    }

    private static function summary(array $vars): ?string
    {
        $v = collect($vars)->except('pesan')->filter(fn ($x) => is_scalar($x) && $x !== '');

        return $v->isEmpty() ? null : 'Jawaban di bot: '.$v->map(fn ($x, $k) => str_replace('_', ' ', $k).': '.$x)->implode('; ');
    }

    private static function wait(Conversation $c, Flow $flow, string $id, array $vars): void
    {
        $c->update(['bot_state' => ['flow' => $flow->id, 'node' => $id, 'vars' => $vars, 'tries' => 0]]);
    }

    private static function finish(Conversation $c, Flow $flow): void
    {
        $flow->increment('finished');
        $c->update(['bot_state' => null]);
    }

    /** Pelanggan menjawab saat alur menunggu. */
    public static function resume(Conversation $c, Message $m): bool
    {
        $s = $c->bot_state;
        $flow = Flow::find($s['flow'] ?? null);
        $node = $flow ? self::node($flow, $s['node'] ?? null) : null;
        if (! $node || ! empty($s['delayed'])) {
            if (! $node) {
                $c->update(['bot_state' => null]);
            }

            return (bool) $node;
        }
        $vars = $s['vars'] ?? [];
        $vars['pesan'] = (string) $m->body;
        $d = $node['data'] ?? [];
        if (preg_match('/^(agen|admin|cs|manusia|operator)$/iu', trim((string) $m->body))) {
            BotDispatcher::handoff($c, 'pelanggan meminta manusia', self::summary($vars));

            return true;
        }

        if ($node['type'] === 'ai') {
            $agent = AiAgent::find($s['ai'] ?? null);
            if ($agent) {
                AgentRunner::reply($c, $m, $agent);

                return true;
            }

            return false;
        }
        if ($node['type'] === 'buttons') {
            $opts = array_values(array_filter($d['options'] ?? [], fn ($o) => trim($o) !== ''));
            $pick = self::pick($opts, $m, $node['id']);
            if ($pick === null) {
                $to = self::next($flow, $node['id'], 'else');
                if ($to) {
                    self::run($c, $flow, $to, $vars, 0);

                    return true;
                }

                return self::retry($c, $s, 'Maaf, pilih salah satu: '.implode(', ', $opts).'. Ketik "admin" untuk bicara dengan manusia.');
            }
            if ($k = self::key($d['save_to'] ?? '')) {
                $vars[$k] = $opts[$pick];
                Actions::setField($c->contact, $k, $opts[$pick]);
            }
            self::run($c, $flow, self::next($flow, $node['id'], 'opt'.$pick) ?? self::next($flow, $node['id']), $vars, 0);

            return true;
        }
        if ($node['type'] === 'question') {
            $value = trim((string) $m->body) ?: ($m->attachments ? '[berkas]' : '');
            $error = self::invalid($d['validate'] ?? 'text', $value);
            if ($error) {
                return self::retry($c, $s, $error);
            }
            if (($d['validate'] ?? '') === 'phone') {
                $value = Phone::normalize($value);
            }
            if ($k = self::key($d['save_to'] ?? '')) {
                $vars[$k] = $value;
                Actions::setField($c->contact, $k, $value);
            }
            self::run($c, $flow, self::next($flow, $node['id']), $vars, 0);

            return true;
        }

        return false;
    }

    private static function key(string $k): string
    {
        return preg_replace('/[^a-z0-9_]/', '', Str::lower(str_replace(' ', '_', trim($k))));
    }

    private static function pick(array $opts, Message $m, string $nodeId): ?int
    {
        $choice = $m->payload['choice']['id'] ?? null;
        if ($choice && str_starts_with($choice, $nodeId.':')) {
            $i = (int) Str::after($choice, ':');

            return isset($opts[$i]) ? $i : null;
        }
        $t = Str::lower(trim((string) $m->body));
        if (ctype_digit($t) && isset($opts[(int) $t - 1])) {
            return (int) $t - 1;
        }
        foreach ($opts as $i => $o) {
            if (Str::lower(trim($o)) === $t) {
                return $i;
            }
        }
        foreach ($opts as $i => $o) {
            if ($t !== '' && mb_strlen($t) >= 3 && (str_contains(Str::lower($o), $t) || str_contains($t, Str::lower(trim($o))))) {
                return $i;
            }
        }

        return null;
    }

    private static function invalid(string $rule, string $v): ?string
    {
        return match ($rule) {
            'phone' => preg_match('/^\+?[\d\s\-]{9,18}$/', $v) ? null : 'Nomornya sepertinya belum lengkap. Coba tulis lagi, contoh 081234567890.',
            'email' => filter_var($v, FILTER_VALIDATE_EMAIL) ? null : 'Alamat emailnya belum benar. Coba tulis lagi ya.',
            'number' => is_numeric(str_replace(['.', ','], '', $v)) ? null : 'Mohon tulis dalam angka.',
            'date' => strtotime($v) ? null : 'Mohon tulis tanggal, contoh 2027-01-15.',
            default => $v !== '' ? null : 'Mohon tulis jawabannya.',
        };
    }

    private static function retry(Conversation $c, array $state, string $text): bool
    {
        $state['tries'] = ($state['tries'] ?? 0) + 1;
        if ($state['tries'] >= 3) {
            BotDispatcher::handoff($c, 'bot tidak memahami jawaban pelanggan', self::summary($state['vars'] ?? []));

            return true;
        }
        $c->update(['bot_state' => $state]);
        self::say($c, ['body' => $text]);

        return true;
    }

    private static function http(array $d, array $ctx, array &$vars): bool
    {
        try {
            $url = Template::render($d['url'] ?? '', $ctx, array_map(fn ($v) => is_scalar($v) ? rawurlencode((string) $v) : '', $vars));
            $req = \App\Support\SafeHttp::to($url)->acceptJson();
            $r = ($d['method'] ?? 'GET') === 'POST' ? $req->post($url, ['contact' => ApiShape::of($ctx['contact']), 'vars' => $vars]) : $req->get($url);
            if (! $r->successful()) {
                return false;
            }
            if ($k = self::key($d['save_to'] ?? '')) {
                $v = ! empty($d['path']) ? data_get($r->json(), $d['path']) : $r->json();
                $vars[$k] = is_scalar($v) ? (string) $v : json_encode($v, JSON_UNESCAPED_UNICODE);
            }

            return true;
        } catch (\Throwable $e) {
            report($e);

            return false;
        }
    }

    public static function resumeDelayed(array $p): void
    {
        $c = Conversation::find($p['conversation']);
        $flow = Flow::find($p['flow']);
        // Batalkan bila manusia sudah mengambil alih atau alur lain berjalan.
        if (! $c || ! $flow || $c->assignee_id || ($c->bot_state['node'] ?? null) !== $p['at_node']) {
            return;
        }
        self::run($c, $flow, $p['node'], $p['vars'] ?? [], 0);
    }

    /** Periksa alur sebelum diterbitkan: jalur buntu, simpul tak terjangkau, isian kosong. */
    public static function lint(array $graph): array
    {
        $nodes = collect($graph['nodes'] ?? []);
        $edges = collect($graph['edges'] ?? []);
        $out = [];
        $start = $nodes->firstWhere('type', 'start');
        if (! $start) {
            return [['level' => 'error', 'node' => null, 'text' => 'Alur belum punya simpul Mulai.']];
        }
        $seen = [];
        $queue = [$start['id']];
        while ($queue) {
            $id = array_shift($queue);
            if (isset($seen[$id])) {
                continue;
            }
            $seen[$id] = true;
            foreach ($edges->where('from', $id) as $e) {
                $queue[] = $e['to'];
            }
        }
        foreach ($nodes as $n) {
            $d = $n['data'] ?? [];
            $label = self::NODES[$n['type']] ?? $n['type'];
            $ports = $edges->where('from', $n['id'])->map(fn ($e) => $e['port'] ?? 'out')->all();
            if (! isset($seen[$n['id']])) {
                $out[] = ['level' => 'warn', 'node' => $n['id'], 'text' => "{$label} tidak terhubung dari Mulai."];
            }
            if (in_array($n['type'], ['message', 'buttons', 'question'], true) && trim($d['text'] ?? '') === '') {
                $out[] = ['level' => 'error', 'node' => $n['id'], 'text' => "{$label} belum diisi teks."];
            }
            if ($n['type'] === 'buttons') {
                $opts = array_values(array_filter($d['options'] ?? [], fn ($o) => trim($o) !== ''));
                if (! $opts) {
                    $out[] = ['level' => 'error', 'node' => $n['id'], 'text' => 'Pilihan tombol belum punya pilihan.'];
                }
                foreach ($opts as $i => $o) {
                    if (! in_array('opt'.$i, $ports, true) && ! in_array('out', $ports, true)) {
                        $out[] = ['level' => 'warn', 'node' => $n['id'], 'text' => "Pilihan \"{$o}\" belum mengarah ke mana pun."];
                    }
                }
            }
            if (in_array($n['type'], ['condition', 'hours', 'split', 'http'], true)) {
                foreach (['yes' => 'Ya', 'no' => 'Tidak'] as $p => $l) {
                    if (! in_array($p, $ports, true)) {
                        $out[] = ['level' => 'warn', 'node' => $n['id'], 'text' => "{$label}: cabang {$l} buntu."];
                    }
                }
            }
            if ($n['type'] === 'start' && ! $ports) {
                $out[] = ['level' => 'error', 'node' => $n['id'], 'text' => 'Mulai belum terhubung ke simpul lain.'];
            }
        }

        return $out;
    }
}
