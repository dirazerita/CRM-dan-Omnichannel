<?php

namespace App\Http\Controllers\PublicSite;

use App\Models\Channel;
use App\Models\ChatLink;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\Survey;
use App\Models\SurveyResponse;
use App\Models\WidgetVisitor;
use App\Omni\Inbound;
use App\Omni\InboundMessage;
use App\Omni\Media;
use App\Services\Surveys;
use App\Support\BusinessHours;
use App\Support\Phone;
use App\Support\Tenant;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;

class WidgetController extends PublicController
{
    private function channel(string $uuid): Channel
    {
        $c = $this->find(Channel::class, $uuid, 'uuid');
        abort_unless($c->type === 'webchat' && $c->is_active, 404);

        return $c;
    }

    public function frame(string $uuid)
    {
        $c = $this->channel($uuid);
        $ws = Tenant::get();
        $hosts = collect(preg_split('/[\s,]+/', (string) $c->setting('domains')))->map(fn ($d) => preg_replace('#^https?://|/.*$#', '', trim($d)))->filter(fn ($d) => preg_match('/^[a-z0-9.-]+(:\d+)?$/i', $d));
        $links = ChatLink::whereNotNull('target')->where('source', 'widget')->limit(5)->get(['name', 'target']);

        return response()->view('widget.frame', ['c' => $c, 'ws' => $ws, 'cfg' => ['id' => $uuid, 'base' => url('/w/'.$uuid), 'greeting' => $c->setting('greeting', 'Halo, ada yang bisa kami bantu?'), 'prechat' => $c->setting('prechat', 'optional'), 'open' => BusinessHours::isOpen(), 'survey' => Survey::where('type', 'csat')->where('is_active', true)->exists()], 'links' => $links])
            ->header('Content-Security-Policy', 'frame-ancestors '.($hosts->isEmpty() ? '*' : $hosts->flatMap(fn ($h) => ["https://{$h}", "https://*.{$h}"])->push("'self'")->implode(' ')));
    }

    public function demo(string $uuid)
    {
        return view('widget.demo', ['c' => $this->channel($uuid), 'ws' => Tenant::get()]);
    }

    private function visitor(Request $r, Channel $c): WidgetVisitor
    {
        return WidgetVisitor::where('channel_id', $c->id)->where('token', (string) $r->input('token'))->with('conversation')->firstOrFail();
    }

    /** Buka sesi pengunjung, atau lanjutkan yang lama. */
    public function start(Request $r, string $uuid)
    {
        $c = $this->channel($uuid);
        $d = $r->validate(['token' => 'nullable|string|max:64', 'page' => 'nullable|string|max:500', 'title' => 'nullable|string|max:190', 'referrer' => 'nullable|string|max:500']);
        $v = ! empty($d['token']) ? WidgetVisitor::where('channel_id', $c->id)->where('token', $d['token'])->first() : null;
        $new = ! $v;
        $v ??= WidgetVisitor::create(['channel_id' => $c->id, 'token' => Str::random(48), 'ip' => $r->ip(), 'user_agent' => Str::limit((string) $r->userAgent(), 190, ''), 'referrer' => $d['referrer'] ?? null, 'last_seen_at' => now()]);
        if (! $new && $v->last_seen_at?->lt(now()->subMinutes(30))) {
            $v->visits++;
        }
        $this->page($v, $d['page'] ?? null, $d['title'] ?? null);

        return response()->json(['token' => $v->token, 'known' => (bool) $v->contact_id] + $this->state($v, 0));
    }

    private function page(WidgetVisitor $v, ?string $url, ?string $title): void
    {
        if ($url && $url !== $v->page_url && preg_match('#^https?://#', $url)) {
            $v->pages = collect($v->pages ?? [])->push(['url' => $url, 'title' => $title, 'at' => now()->toIso8601String()])->take(-20)->values()->all();
            $v->page_url = $url;
            $v->page_title = $title;
        }
        $v->last_seen_at = now();
        $v->save();
    }

    private function limit(WidgetVisitor $v): void
    {
        abort_if(RateLimiter::tooManyAttempts('widget:'.$v->id, 20), 429, 'Terlalu banyak pesan. Tunggu sebentar.');
        RateLimiter::hit('widget:'.$v->id, 60);
    }

    public function send(Request $r, string $uuid)
    {
        $c = $this->channel($uuid);
        $d = $r->validate(['token' => 'required|string|max:64', 'text' => 'required|string|max:4000', 'choice' => 'nullable|string|max:100', 'name' => 'nullable|string|max:100', 'phone' => 'nullable|string|max:30', 'after' => 'nullable|integer']);
        $v = $this->visitor($r, $c);
        $this->limit($v);
        $this->deliver($c, $v, new InboundMessage(userId: 'v'.$v->id, externalId: 'w-'.Str::uuid(), text: $d['text'], payload: ! empty($d['choice']) ? ['choice' => ['id' => $d['choice'], 'title' => $d['text']]] : [], name: $d['name'] ?? $v->contact?->name ?? 'Pengunjung '.$v->id, phone: Phone::normalize($d['phone'] ?? null), at: now()));

        return response()->json($this->state($v->fresh(), (int) ($d['after'] ?? 0)));
    }

    private function deliver(Channel $c, WidgetVisitor $v, InboundMessage $in): void
    {
        Inbound::process($c, [$in]);
        Tenant::set($c->workspace);
        $m = Message::where('channel_id', $c->id)->where('external_id', $in->externalId)->first();
        abort_unless($m, 422, 'Pesan tidak bisa dikirim.');
        $v->update(['conversation_id' => $m->conversation_id, 'contact_id' => $m->conversation->contact_id, 'typing' => null, 'typing_at' => null, 'last_seen_at' => now()]);
    }

    public function upload(Request $r, string $uuid)
    {
        $c = $this->channel($uuid);
        $r->validate(['token' => 'required|string|max:64', 'file' => 'required|file|mimes:jpg,jpeg,png,webp,gif,pdf,doc,docx,xls,xlsx,mp4,mp3,ogg|max:10240'], [], ['file' => 'berkas']);
        $v = $this->visitor($r, $c);
        $this->limit($v);
        $f = Media::upload($r->file('file'), $c->workspace_id);
        $this->deliver($c, $v, new InboundMessage(userId: 'v'.$v->id, externalId: 'w-'.Str::uuid(), type: $f['type'], attachments: [$f], name: $v->contact?->name ?? 'Pengunjung '.$v->id, at: now()));

        return response()->json($this->state($v->fresh(), $r->integer('after')));
    }

    /** Dipanggil widget tiap beberapa detik: kirim keadaan mengetik, terima pesan baru. */
    public function sync(Request $r, string $uuid)
    {
        $c = $this->channel($uuid);
        $d = $r->validate(['token' => 'required|string|max:64', 'after' => 'nullable|integer', 'typing' => 'nullable|string|max:500', 'page' => 'nullable|string|max:500', 'title' => 'nullable|string|max:190', 'seen' => 'nullable|boolean']);
        $v = $this->visitor($r, $c);
        $typing = trim((string) ($d['typing'] ?? ''));
        $v->fill(['typing' => $typing ?: null, 'typing_at' => $typing ? now() : null]);
        $this->page($v, $d['page'] ?? null, $d['title'] ?? null);
        if ($r->boolean('seen') && $v->conversation_id) {
            Message::where('conversation_id', $v->conversation_id)->where('direction', 'out')->whereIn('status', ['sent', 'delivered'])->update(['status' => 'read', 'read_at' => now()]);
        }

        return response()->json($this->state($v, (int) ($d['after'] ?? 0)));
    }

    public function rate(Request $r, string $uuid)
    {
        $c = $this->channel($uuid);
        $d = $r->validate(['token' => 'required|string|max:64', 'score' => 'required|integer|between:1,5', 'comment' => 'nullable|string|max:1000']);
        $v = $this->visitor($r, $c);
        $s = Survey::where('type', 'csat')->where('is_active', true)->first();
        abort_unless($s && $v->conversation, 422);
        $x = SurveyResponse::firstOrCreate(['survey_id' => $s->id, 'conversation_id' => $v->conversation_id], ['token' => Str::random(32), 'contact_id' => $v->contact_id, 'user_id' => $v->conversation->assignee_id]);
        if (! $x->answered_at) {
            Surveys::answer($x, (int) $d['score'], $d['comment'] ?? null);
        }

        return response()->json(['ok' => true]);
    }

    private function state(WidgetVisitor $v, int $after): array
    {
        $c = $v->conversation_id ? Conversation::with('assignee')->find($v->conversation_id) : null;
        // Riwayat memuat semua percakapan pengunjung ini, juga yang sudah selesai.
        $ids = $c ? Conversation::where('contact_identity_id', $c->contact_identity_id)->pluck('id') : collect();
        $rows = $c ? Message::whereIn('conversation_id', $ids)->whereIn('direction', ['in', 'out'])->whereNotIn('status', ['scheduled', 'failed'])->where('id', '>', $after)->with('user')->latest('id')->limit(80)->get()->reverse()->values() : collect();

        return ['messages' => $rows->map(fn ($m) => ['id' => $m->id, 'dir' => $m->direction, 'text' => $m->body, 'who' => match ($m->sender_type) {
            'user' => explode(' ', (string) $m->user?->name)[0], 'ai' => $c->channel?->aiAgent?->name ?? 'Asisten', default => null
        }, 'ai' => $m->sender_type === 'ai', 'at' => waktu($m->created_at, 'H:i'), 'files' => collect($m->attachments ?? [])->filter(fn ($a) => isset($a['path']))->map(fn ($a) => ['type' => $a['type'] ?? 'file', 'name' => $a['name'] ?? 'Berkas', 'url' => asset('storage/'.$a['path'])])->values(),
            'options' => collect($m->payload['buttons'] ?? $m->payload['list']['rows'] ?? [])->map(fn ($b) => ['id' => (string) ($b['id'] ?? Str::slug($b['title'])), 'title' => $b['title']])->values(), 'link' => $m->payload['url_button'] ?? null]),
            'agent' => $c?->assignee && $c->status === 'open' ? ['name' => explode(' ', $c->assignee->name)[0]] : null, 'resolved' => $c?->status === 'resolved', 'rated' => $c ? SurveyResponse::where('conversation_id', $c->id)->whereNotNull('answered_at')->exists() : false];
    }
}
