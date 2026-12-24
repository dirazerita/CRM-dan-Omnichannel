<?php

namespace App\Http\Controllers;

use App\Models\AiAgent;
use App\Models\Channel;
use App\Models\Flow;
use App\Models\Team;
use App\Models\WebhookLog;
use App\Omni\ChannelTypes;
use App\Support\Audit;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class ChannelController extends Controller
{
    public function index()
    {
        return view('channels.index', ['rows' => Channel::withCount('conversations')->with('aiAgent', 'team')->orderByDesc('is_active')->orderBy('id')->get(), 'types' => ChannelTypes::all()]);
    }

    public function create(string $type)
    {
        $def = ChannelTypes::all()[$type] ?? abort(404);

        return view('channels.form', ['c' => null, 'type' => $type, 'def' => $def, 'pending' => session('verify_'.$type) ?? tap(Str::random(24), fn ($v) => session(['verify_'.$type => $v]))] + $this->lists());
    }

    private function lists(): array
    {
        return ['agents' => AiAgent::pluck('name', 'id'), 'flows' => Flow::whereNotNull('graph')->pluck('name', 'id'), 'teams' => Team::pluck('name', 'id')];
    }

    private function input(Request $r, string $type, ?Channel $c): array
    {
        $def = ChannelTypes::all()[$type] ?? abort(404);
        $demo = $r->boolean('is_demo') && $type !== 'webchat';
        $rules = ['name' => 'required|string|max:120', 'is_demo' => 'boolean', 'is_active' => 'boolean', 'team_id' => ['nullable', $this->own('teams')], 'flow_id' => ['nullable', $this->own('flows')], 'ai_agent_id' => ['nullable', $this->own('ai_agents')], 'settings' => 'nullable|array', 'settings.*' => 'nullable|string|max:2000'];
        $names = [];
        foreach ($def['fields'] as [$k, $label, $t, $need]) {
            $has = $c && filled($c->cred($k));
            $rules['cred.'.$k] = ($need && ! $demo && ! ($t === 'password' && $has) ? 'required' : 'nullable').'|string|max:3000';
            $names['cred.'.$k] = $label;
        }
        $d = $r->validate($rules, [], $names);
        $cred = $c?->credentials ?? [];
        foreach ($def['fields'] as [$k, , $t]) {
            $v = $d['cred'][$k] ?? null;
            // Kata sandi yang dikosongkan berarti tetap memakai yang lama.
            if (filled($v) || $t !== 'password') {
                $cred[$k] = filled($v) ? trim($v) : null;
            }
        }

        return ['name' => $d['name'], 'is_demo' => $demo, 'is_active' => $r->boolean('is_active'), 'team_id' => $d['team_id'] ?? null, 'flow_id' => $d['flow_id'] ?? null, 'ai_agent_id' => $d['ai_agent_id'] ?? null, 'credentials' => array_filter($cred, fn ($v) => $v !== null), 'settings' => array_merge($c?->settings ?? [], $d['settings'] ?? [])];
    }

    public function store(Request $r)
    {
        $type = $r->validate(['type' => 'required|string|max:30'])['type'];
        $d = $this->input($r, $type, null);
        \App\Support\Quota::check('channels');
        $d['settings']['verify_token'] = session('verify_'.$type) ?: Str::random(24);
        $c = Channel::create($d + ['type' => $type, 'status' => $d['is_demo'] ? 'demo' : ($type === 'webchat' ? 'connected' : 'new')]);
        session()->forget('verify_'.$type);
        Audit::log('tambah', $c, 'Menambah kanal '.$c->name);

        return redirect()->route('channels.edit', $c)->with('ok', $d['is_demo'] ? 'Kanal demo siap dicoba di simulator' : 'Kanal disimpan. Pasang alamat webhook, lalu uji sambungannya.');
    }

    public function edit(Channel $channel)
    {
        return view('channels.form', ['c' => $channel, 'type' => $channel->type, 'def' => $channel->def(), 'pending' => $channel->setting('verify_token'), 'logs' => WebhookLog::where('channel_id', $channel->id)->latest('id')->limit(10)->get()] + $this->lists());
    }

    public function update(Request $r, Channel $channel)
    {
        $was = $channel->is_demo;
        $channel->fill($this->input($r, $channel->type, $channel));
        if ($channel->is_demo !== $was) {
            $channel->status = $channel->is_demo ? 'demo' : 'new';
            $channel->status_note = null;
        }
        $channel->save();
        Audit::log('ubah', $channel, 'Mengubah kanal '.$channel->name, ['kunci' => 'diperbarui']);

        return $this->done('Kanal disimpan');
    }

    public function test(Channel $channel)
    {
        if ($channel->is_demo) {
            return $this->done('Ini kanal demo, jadi tidak ada sambungan yang diuji. Coba lewat simulator.');
        }
        try {
            $note = $channel->driver()->test();
            $channel->update(['status' => 'connected', 'status_note' => $note, 'last_checked_at' => now()]);

            return $this->done('Tersambung: '.$note);
        } catch (\Throwable $e) {
            report($e);
            $channel->update(['status' => 'error', 'status_note' => Str::limit($e->getMessage(), 480), 'last_checked_at' => now()]);

            return back()->with('gagal', 'Belum tersambung: '.Str::limit($e->getMessage(), 250));
        }
    }

    public function destroy(Channel $channel)
    {
        abort_if($channel->conversations()->exists(), 422, 'Kanal ini punya riwayat percakapan. Nonaktifkan saja supaya riwayatnya tidak hilang.');
        Audit::log('hapus', $channel, 'Menghapus kanal '.$channel->name);
        $channel->delete();

        return redirect()->route('channels.index')->with('ok', 'Kanal dihapus');
    }

    /** Kirim pemilik ke halaman masuk penyedia untuk memberi izin. */
    public function connect(Request $r, Channel $channel)
    {
        abort_unless(! empty($channel->def()['oauth']) && ! $channel->is_demo, 404);
        $state = Str::random(40);
        $verifier = Str::random(64);
        session(['oauth_kanal' => ['state' => $state, 'verifier' => $verifier, 'channel' => $channel->id, 'at' => time()]]);
        try {
            return redirect()->away($channel->driver()->authUrl(route('channels.oauth'), $state, $verifier));
        } catch (\App\Omni\ChannelException $e) {
            return back()->with('gagal', $e->getMessage());
        }
    }

    public function oauth(Request $r)
    {
        $s = session()->pull('oauth_kanal');
        if (! $s || time() - $s['at'] > 900 || ! hash_equals($s['state'], (string) $r->query('state'))) {
            return redirect()->route('channels.index')->with('gagal', 'Sambungan ini sudah kedaluwarsa. Tekan Hubungkan akun sekali lagi.');
        }
        $c = Channel::findOrFail($s['channel']);
        $to = redirect()->route('channels.edit', $c);
        if (! $r->filled('code')) {
            return $to->with('gagal', 'Izin belum diberikan'.($r->filled('error') ? ': '.Str::limit((string) $r->query('error_description', $r->query('error')), 200) : '.'));
        }
        try {
            $c->driver()->exchange((string) $r->query('code'), route('channels.oauth'), $s['verifier']);
            $note = $c->fresh()->driver()->test();
            $c->fresh()->update(['status' => 'connected', 'status_note' => $note, 'last_checked_at' => now()]);
            Audit::log('ubah', $c, 'Menghubungkan akun ke kanal '.$c->name);

            return $to->with('ok', $note);
        } catch (\Throwable $e) {
            report($e);
            $c->fresh()->update(['status' => 'error', 'status_note' => Str::limit($e->getMessage(), 480), 'last_checked_at' => now()]);

            return $to->with('gagal', Str::limit($e->getMessage(), 250));
        }
    }

    /** Tarik kontak dan riwayat chat dari aplikasi WhatsApp Business di HP. */
    public function coexist(Channel $channel)
    {
        abort_unless($channel->type === 'whatsapp' && ! $channel->is_demo, 404);
        try {
            \App\Omni\Coexistence::start($channel);
        } catch (\Throwable $e) {
            report($e);

            return back()->with('gagal', 'Riwayat belum bisa ditarik. '.Str::limit($e->getMessage(), 250));
        }

        return $this->done('Diminta ke Meta. Riwayat masuk bertahap lewat webhook.');
    }

    /** Nyalakan panggilan WhatsApp di nomor ini. */
    public function calling(Request $r, Channel $channel)
    {
        abort_unless($channel->type === 'whatsapp', 404);
        \App\Voice\WhatsAppCalls::enable($channel, $r->boolean('on'));

        return $this->done($r->boolean('on') ? 'Panggilan WhatsApp dinyalakan' : 'Panggilan WhatsApp dimatikan');
    }
}
