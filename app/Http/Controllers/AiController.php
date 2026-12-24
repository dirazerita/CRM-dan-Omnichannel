<?php

namespace App\Http\Controllers;

use App\Ai\AgentRunner;
use App\Ai\Knowledge;
use App\Ai\Llm;
use App\Ai\Toolbox;
use App\Models\AiAction;
use App\Models\AiAgent;
use App\Models\AiQuestion;
use App\Models\AiRun;
use App\Models\AiSource;
use App\Models\AiTest;
use App\Models\Channel;
use App\Models\Contact;
use App\Models\Conversation;
use App\Models\KbArticle;
use App\Services\Reports;
use App\Support\Audit;
use App\Support\Tenant;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

class AiController extends Controller
{
    public const SCHEDULES = ['always' => 'Setiap saat', 'open' => 'Hanya saat jam kerja', 'closed' => 'Hanya di luar jam kerja', 'off' => 'Tidak otomatis'];

    public function index()
    {
        [$a, $b] = Reports::range('30d');

        return view('ai.index', ['agents' => AiAgent::withCount('runs')->orderBy('id')->get(), 'channels' => Channel::whereNotNull('ai_agent_id')->get()->groupBy('ai_agent_id'), 'pending' => AiAction::where('status', 'pending')->with('agent', 'conversation.contact')->latest('id')->limit(20)->get(), 'stats' => Reports::ai($a, $b), 'questions' => AiQuestion::where('status', 'open')->count(), 'sources' => AiSource::count() + KbArticle::where('use_for_ai', true)->where('status', 'published')->count()]);
    }

    public function agent(AiAgent $agent)
    {
        return view('ai.agent', ['a' => $agent, 'tools' => Toolbox::all(), 'channels' => Channel::orderBy('name')->get(['id', 'name', 'type', 'ai_agent_id']), 'tests' => $agent->tests()->orderBy('id')->get(), 'runs' => $agent->runs()->where('purpose', 'reply')->latest('id')->limit(8)->get()]);
    }

    public function saveAgent(Request $r, ?AiAgent $agent = null)
    {
        $tools = array_keys(Toolbox::all());
        $new = ! $agent?->exists;
        $d = $r->validate(['name' => 'required|string|max:60', 'role' => 'required|in:'.implode(',', array_keys(AgentRunner::ROLES)), 'tone' => ($new ? 'nullable' : 'required').'|in:'.implode(',', array_keys(AgentRunner::TONES)), 'instructions' => 'nullable|string|max:20000', 'guardrails' => 'nullable|string|max:5000', 'handoff_rules' => 'nullable|string|max:5000', 'tools' => 'nullable|array', 'tools.*' => 'in:'.implode(',', $tools), 'approval_tools' => 'nullable|array', 'approval_tools.*' => 'in:'.implode(',', $tools), 'schedule' => 'nullable|in:'.implode(',', array_keys(self::SCHEDULES)), 'traffic_percent' => 'nullable|integer|between:0,100', 'max_replies' => 'nullable|integer|between:1,200', 'wait_seconds' => 'nullable|integer|between:0,12', 'is_active' => 'boolean', 'channels' => 'nullable|array', 'channels.*' => [$this->own('channels')]]);
        $ch = $d['channels'] ?? [];
        unset($d['channels']);
        if ($new) {
            // Agen baru belum menjawab siapa pun sampai dipasang ke kanal.
            $agent = AiAgent::create($d + ['tone' => 'ramah', 'tools' => ['cari_pengetahuan', 'cari_produk', 'cek_pesanan', 'serahkan_ke_manusia'], 'approval_tools' => [], 'handoff_rules' => "Pelanggan meminta bicara dengan manusia.\nPelanggan marah atau menyampaikan keluhan serius.\nMenyangkut pengembalian uang."]);

            return redirect()->route('ai.agent', $agent)->with('ok', 'Agen dibuat. Lengkapi instruksinya, coba, lalu pasang ke kanal.');
        }
        $agent->update(['tools' => array_values(array_unique(array_merge($d['tools'] ?? [], ['serahkan_ke_manusia']))), 'approval_tools' => array_values($d['approval_tools'] ?? [])] + $d);
        Channel::where('ai_agent_id', $agent->id)->whereNotIn('id', $ch)->update(['ai_agent_id' => null]);
        Channel::whereIn('id', $ch)->update(['ai_agent_id' => $agent->id]);

        return $this->done('Agen disimpan');
    }

    public function deleteAgent(AiAgent $agent)
    {
        Channel::where('ai_agent_id', $agent->id)->update(['ai_agent_id' => null]);
        Audit::log('hapus', $agent, 'Menghapus agen AI '.$agent->name);
        $agent->delete();

        return redirect()->route('ai.index')->with('ok', 'Agen dihapus');
    }

    /** Percakapan bohongan di memori. Alat yang mengubah data hanya dicatat, tidak dijalankan. */
    private function dry(AiAgent $agent, string $q, array $history = []): array
    {
        $c = new Conversation(['status' => 'open']);
        $c->setRelation('contact', new Contact(['name' => 'Pelanggan Uji', 'points' => 0]));
        $c->setRelation('workspace', Tenant::get());
        $h = collect($history)->map(fn ($m) => ['role' => ($m['role'] ?? '') === 'assistant' ? 'assistant' : 'user', 'content' => mb_substr((string) ($m['content'] ?? ''), 0, 4000)])->filter(fn ($m) => $m['content'] !== '')->take(-20)->values()->all();

        return AgentRunner::think($agent, $c, $q, [...$h, ['role' => 'user', 'content' => $q]], true);
    }

    public function simulate(Request $r, AiAgent $agent)
    {
        $d = $r->validate(['question' => 'required|string|max:2000', 'history' => 'nullable|array|max:40']);
        $x = $this->dry($agent, $d['question'], $d['history'] ?? []);

        return response()->json(['text' => $x['text'], 'handoff' => $x['handoff'], 'steps' => collect($x['run']->steps)->map(fn ($s) => ['tool' => Toolbox::all()[$s['tool']][0] ?? $s['tool'], 'result' => $s['result']])->all(), 'ms' => $x['run']->latency_ms, 'error' => $x['run']->status === 'error' ? $x['run']->error : null]);
    }

    public function saveTest(Request $r, AiAgent $agent)
    {
        $agent->tests()->create($r->validate(['question' => 'required|string|max:500', 'must_contain' => 'nullable|string|max:500', 'expect_handoff' => 'boolean']));

        return $this->done('Soal uji ditambahkan');
    }

    public function runTests(AiAgent $agent)
    {
        $ok = $n = 0;
        foreach ($agent->tests()->limit(30)->get() as $t) {
            $x = $this->dry($agent, $t->question);
            $text = mb_strtolower($x['text']);
            $pass = $t->expect_handoff ? $x['handoff'] !== null : ($x['text'] !== '' && collect(explode(',', (string) $t->must_contain))->map(fn ($w) => mb_strtolower(trim($w)))->filter()->every(fn ($w) => str_contains($text, $w)));
            $t->update(['last_answer' => $x['text'] ?: 'Diserahkan ke manusia: '.$x['handoff'], 'passed' => $pass, 'ran_at' => now()]);
            $n++;
            $ok += (int) $pass;
        }

        return $n ? $this->done("{$ok} dari {$n} soal lulus") : back()->with('gagal', 'Tambahkan soal uji dulu.');
    }

    public function deleteTest(AiTest $test)
    {
        $test->delete();

        return $this->done('Soal dihapus');
    }

    public function knowledge()
    {
        return view('ai.knowledge', ['sources' => AiSource::latest('id')->get(), 'articles' => KbArticle::where('use_for_ai', true)->where('status', 'published')->count(), 'questions' => AiQuestion::where('status', 'open')->orderByDesc('count')->latest('id')->limit(40)->get()]);
    }

    public function saveSource(Request $r, ?AiSource $source = null)
    {
        $new = ! $source?->exists;
        $d = $r->validate(['type' => ($new ? 'required' : 'nullable').'|in:text,url,file', 'title' => 'required|string|max:190', 'url' => 'nullable|required_if:type,url|url:http,https|max:500', 'content' => 'nullable|required_if:type,text|string|max:500000', 'file' => 'nullable|required_if:type,file|file|mimes:pdf,txt,md,csv|max:15360']);
        $s = $new ? new AiSource(['type' => $d['type']]) : $source;
        $s->fill(array_filter(['title' => $d['title'], 'url' => $d['url'] ?? null, 'content' => $d['content'] ?? null], fn ($v) => $v !== null));
        if ($r->hasFile('file')) {
            $f = $r->file('file');
            try {
                $s->content = strtolower($f->getClientOriginalExtension()) === 'pdf' ? Knowledge::pdfText($f->getRealPath()) : mb_convert_encoding(file_get_contents($f->getRealPath()), 'UTF-8', 'UTF-8');
            } catch (\Throwable $e) {
                report($e);

                return back()->with('gagal', 'PDF ini tidak bisa dibaca. Coba salin teksnya langsung.');
            }
        }
        $s->status = 'ready';
        $s->save();
        Knowledge::ingest($s);

        return $s->status === 'error' ? back()->with('gagal', $s->title.': '.$s->error) : $this->done('Pengetahuan disimpan dan siap dipakai AI');
    }

    public function deleteSource(AiSource $source)
    {
        Knowledge::forget('source', $source->id);
        $source->delete();

        return $this->done('Sumber dihapus');
    }

    /** Jawab pertanyaan yang belum bisa dijawab AI, langsung jadi pengetahuan. */
    public function question(Request $r, AiQuestion $question)
    {
        $d = $r->validate(['answer' => 'nullable|string|max:10000', 'skip' => 'boolean']);
        if ($r->boolean('skip')) {
            $question->update(['status' => 'skipped']);

            return $this->done('Pertanyaan dilewati');
        }
        abort_unless(filled($d['answer'] ?? null), 422, 'Tulis jawabannya dulu.');
        $s = AiSource::create(['type' => 'text', 'title' => $question->question, 'content' => "Tanya: {$question->question}\nJawab: {$d['answer']}"]);
        Knowledge::ingest($s);
        $question->update(['status' => 'answered']);

        return $this->done('Jawaban disimpan. AI memakainya mulai sekarang.');
    }

    public function logs(Request $r)
    {
        return view('ai.logs', ['rows' => AiRun::with('agent', 'conversation.contact')->when($r->query('status'), fn ($q, $v) => $q->where('status', $v))->when($r->query('agen'), fn ($q, $v) => $q->where('ai_agent_id', $v))->latest('id')->paginate(30)->withQueryString(), 'agents' => AiAgent::pluck('name', 'id')]);
    }

    /** Penyedia suara ke teks, terpisah dari model bahasa. */
    public function voice(Request $r)
    {
        $ws = Tenant::get();
        if ($r->boolean('clear')) {
            $ws->putSecrets(['ai.stt_key' => null]);

            return $this->done('Suara ke teks dimatikan');
        }
        $d = $r->validate(['url' => 'nullable|url:https|max:300', 'model' => 'required|string|max:120', 'key' => 'nullable|string|max:500', 'lang' => 'nullable|alpha|max:5']);
        $ws->putSettings(['ai.stt_url' => $d['url'] ?? null, 'ai.stt_model' => $d['model'], 'ai.stt_lang' => $d['lang'] ?? 'id']);
        if (filled($d['key'] ?? null)) {
            $ws->putSecrets(['ai.stt_key' => trim($d['key'])]);
        }

        return $this->done('Disimpan. Kirim satu pesan suara untuk mencobanya.');
    }

    public function provider(Request $r)
    {
        $d = $r->validate(['provider' => 'required|in:anthropic,compatible', 'model' => 'nullable|string|max:120', 'base_url' => 'nullable|required_if:provider,compatible|url:https|max:300', 'effort' => 'nullable|in:low,medium,high', 'key' => 'nullable|string|max:500', 'clear' => 'boolean']);
        $ws = Tenant::get();
        if ($r->boolean('clear')) {
            $ws->putSecrets(['ai.key' => null]);

            return $this->done('Kunci AI dihapus. Agen kembali ke mode demo.');
        }
        $ws->putSettings(['ai.provider' => $d['provider'], 'ai.model' => $d['model'] ?? null, 'ai.base_url' => $d['base_url'] ?? null, 'ai.effort' => $d['effort'] ?? 'low']);
        if (filled($d['key'] ?? null)) {
            $ws->putSecrets(['ai.key' => trim($d['key'])]);
        }
        Tenant::set($ws->fresh());
        if (! Llm::ready()) {
            return $this->done('Pengaturan disimpan. Isi kunci untuk menyalakan AI.');
        }
        try {
            Llm::chat('Balas dengan satu kata: siap', [['role' => 'user', 'content' => 'Tes sambungan']]);

            return $this->done('Kunci AI bekerja');
        } catch (\Throwable $e) {
            report($e);

            return back()->with('gagal', 'Kunci tersimpan, tetapi tesnya gagal: '.mb_substr($e->getMessage(), 0, 200));
        }
    }

    public function decide(Request $r, AiAction $action)
    {
        $ok = $r->validate(['ok' => 'required|boolean'])['ok'];
        $x = Toolbox::decide($action, (bool) $ok);

        return $this->done($x);
    }
}
