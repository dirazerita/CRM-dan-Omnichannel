<?php

namespace App\Http\Controllers;

use App\Ai\Assist;
use App\Ai\Llm;
use App\Models\AiAction;
use App\Models\CannedResponse;
use App\Models\Channel;
use App\Models\Contact;
use App\Models\Conversation;
use App\Models\Deal;
use App\Models\Macro;
use App\Models\Message;
use App\Models\MessageTemplate;
use App\Models\Order;
use App\Models\Product;
use App\Models\SavedView;
use App\Models\Survey;
use App\Models\Tag;
use App\Models\Task;
use App\Models\Team;
use App\Models\Ticket;
use App\Models\User;
use App\Models\WidgetVisitor;
use App\Omni\ChannelException;
use App\Omni\Media;
use App\Omni\Outbound;
use App\Services\Actions;
use App\Services\Conversations;
use App\Services\Deals;
use App\Services\Notifier;
use App\Services\Orders;
use App\Services\Router;
use App\Services\Tickets;
use App\Support\Audit;
use App\Support\Tenant;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

class InboxController extends Controller
{
    private const VIEWS = ['mine' => 'Chat saya', 'unassigned' => 'Belum ditugaskan', 'open' => 'Semua terbuka', 'mentions' => 'Menyebut saya', 'late' => 'Lewat batas waktu', 'bot' => 'Ditangani bot', 'snoozed' => 'Ditunda', 'resolved' => 'Selesai'];

    public function index(Request $r)
    {
        $u = $r->user();
        $ws = Tenant::get();
        $people = $this->people();

        return view('inbox.index', [
            'cfg' => [
                'open' => $r->integer('c') ?: null, 'filters' => array_filter($r->only('view', 'channel', 'q', 'label', 'assignee')), 'views' => SavedView::where('entity', 'inbox')->where(fn ($q) => $q->whereNull('user_id')->orWhere('user_id', $u->id))->get(['id', 'name', 'filters']),
                'canned' => CannedResponse::where(fn ($q) => $q->whereNull('user_id')->orWhere('user_id', $u->id))->orderBy('shortcut')->get(['id', 'shortcut', 'title', 'body']), 'macros' => Macro::orderBy('name')->get(['id', 'name']),
                'agents' => $people->map(fn ($n, $id) => ['id' => $id, 'name' => $n])->values(), 'products' => \App\Services\Catalog::flat(),
                'me' => $u->id, 'meName' => explode(' ', $u->name)[0], 'business' => $ws->name, 'undo' => $u->preferences['undo'] ?? 0, 'autoNext' => $u->preferences['auto_next'] ?? true, 'askClose' => (bool) Tenant::setting('inbox.ask_category'),
                'meta' => ['ai' => Llm::ready(), 'priorities' => Conversation::PRIORITIES],
            ],
            'viewNames' => self::VIEWS, 'channels' => Channel::orderBy('name')->get(['id', 'name', 'type', 'is_demo']), 'teams' => Team::orderBy('name')->pluck('name', 'id'), 'people' => $people, 'tags' => Tag::orderBy('name')->pluck('name'),
            'categories' => array_values(array_filter(array_map('trim', explode("\n", (string) Tenant::setting('inbox.close_categories', "Pertanyaan produk\nPesanan\nKeluhan\nPengembalian\nLainnya"))))),
            'stages' => \App\Models\LifecycleStage::orderBy('position')->pluck('name', 'id'), 'surveys' => Survey::where('is_active', true)->pluck('name', 'id'),
        ]);
    }

    private function query(Request $r): Builder
    {
        $u = $r->user();
        $q = Conversation::visibleTo($u);
        $view = $r->query('view', 'open');
        match ($view) {
            'mine' => $q->where('status', 'open')->where('assignee_id', $u->id),
            'unassigned' => $q->where('status', 'open')->whereNull('assignee_id'),
            'mentions' => $q->whereHas('participants', fn ($p) => $p->where('users.id', $u->id))->where('status', '!=', 'resolved'),
            'late' => $q->where('status', 'open')->where('sla_breached', true)->whereNotNull('waiting_since'),
            'bot' => $q->where('status', 'open')->where('bot_active', true),
            'snoozed' => $q->where('status', 'snoozed'), 'resolved' => $q->where('status', 'resolved'), 'all' => null,
            default => $q->where('status', 'open'),
        };
        if ($s = trim((string) $r->query('q'))) {
            $q->where(fn ($w) => $w->whereHas('contact', fn ($c) => $c->search($s))->orWhere('last_preview', 'like', "%{$s}%")->orWhereHas('messages', fn ($m) => $m->where('body', 'like', "%{$s}%")));
        }

        return $q->when($r->query('channel'), fn ($x, $v) => $x->where('channel_id', $v))->when($r->query('team'), fn ($x, $v) => $x->where('team_id', $v))
            ->when($r->query('assignee'), fn ($x, $v) => $x->where('assignee_id', $v))->when($r->query('priority'), fn ($x, $v) => $x->where('priority', $v))
            ->when($r->query('kind'), fn ($x, $v) => $x->where('kind', $v))->when($r->query('label'), fn ($x, $v) => $x->whereHas('tags', fn ($t) => $t->where('name', $v)));
    }

    public function list(Request $r)
    {
        $u = $r->user();
        $per = $r->integer('limit') ? min(300, $r->integer('limit')) : 30;
        $page = max(1, $r->integer('page', 1));
        $q = $this->query($r)->with('contact:id,workspace_id,name,avatar_path,phone', 'channel:id,workspace_id,type,name,is_demo', 'assignee:id,name', 'tags:id,name,color');
        match ($r->query('sort')) {
            'wait' => $q->orderByRaw('waiting_since is null')->orderBy('waiting_since'),
            'prio' => $q->orderByRaw("case priority when 'urgent' then 0 when 'high' then 1 when 'normal' then 2 else 3 end")->orderByDesc('last_message_at'),
            default => $q->orderByDesc('last_message_at')->orderByDesc('id'),
        };
        $rows = $q->skip(($page - 1) * $per)->take($per + 1)->get();
        $base = fn () => Conversation::visibleTo($u)->where('status', 'open');
        $open = null;
        if ($id = $r->integer('open')) {
            $c = Conversation::visibleTo($u)->with('contact', 'channel', 'assignee', 'tags')->find($id);
            if ($c) {
                $open = $this->live($r, $c);
            }
        }

        return ['items' => $rows->take($per)->map(fn ($c) => $this->row($c))->values(), 'more' => $rows->count() > $per, 'open' => $open,
            'counts' => ['mine' => $base()->where('assignee_id', $u->id)->count(), 'unassigned' => $base()->whereNull('assignee_id')->count(), 'open' => $base()->count(), 'late' => $base()->where('sla_breached', true)->whereNotNull('waiting_since')->count(), 'bot' => $base()->where('bot_active', true)->count(), 'unread' => $base()->where('unread_count', '>', 0)->count()]];
    }

    /** Pembaruan percakapan yang sedang dibuka: pesan baru, status kirim, siapa yang sedang membuka dan mengetik. */
    private function live(Request $r, Conversation $c): array
    {
        $u = $r->user();
        $key = "hadir:{$c->id}";
        $here = array_filter(Cache::get($key, []), fn ($x) => $x['at'] > time() - 12);
        $here[$u->id] = ['name' => explode(' ', $u->name)[0], 'at' => time(), 'typing' => $r->boolean('typing')];
        Cache::put($key, $here, 60);
        unset($here[$u->id]);
        if ($c->unread_count && ! $r->boolean('typing')) {
            $this->markRead($c);
        }
        $typing = $c->channel->type === 'webchat' ? WidgetVisitor::where('conversation_id', $c->id)->where('typing_at', '>', now()->subSeconds(8))->value('typing') : null;

        return ['id' => $c->id, 'c' => $this->state($c), 'others' => array_values($here), 'typing' => $typing,
            'changed' => $c->messages()->with('user', 'replyTo')->where(fn ($q) => $q->where('id', '>', $r->integer('after'))->orWhere('updated_at', '>=', now()->subSeconds(12)))->orderBy('id')->limit(100)->get()->map(fn ($m) => $this->message($m))];
    }

    private function row(Conversation $c): array
    {
        return ['id' => $c->id, 'name' => $c->contact->name, 'initials' => User::initialsOf($c->contact->name), 'hue' => crc32($c->contact->name) % 360, 'avatar' => $c->contact->avatar_path ? asset('storage/'.$c->contact->avatar_path) : null,
            'type' => $c->channel->type, 'channel' => $c->channel->name, 'demo' => $c->channel->is_demo && $c->channel->type !== 'webchat', 'preview' => $c->last_preview, 'out' => $c->last_direction === 'out', 'kind' => $c->kind, 'unread' => $c->unread_count,
            'at' => $c->last_message_at?->timezone(tz())->isToday() ? waktu($c->last_message_at, 'H:i') : waktu($c->last_message_at, 'j M'), 'assignee' => $c->assignee?->name, 'priority' => $c->priority, 'status' => $c->status, 'bot' => $c->bot_active,
            'due' => $c->sla_due_at?->toIso8601String(), 'late' => $c->sla_breached && $c->waiting_since, 'tags' => $c->tags->map(fn ($t) => ['name' => $t->name, 'color' => $t->color])];
    }

    private function state(Conversation $c): array
    {
        return ['id' => $c->id, 'status' => $c->status, 'assignee_id' => $c->assignee_id, 'assignee' => $c->assignee?->name, 'team_id' => $c->team_id, 'priority' => $c->priority, 'bot' => $c->bot_active, 'in_flow' => (bool) $c->bot_state, 'window' => $c->window_expires_at?->toIso8601String(),
            'due' => $c->sla_due_at?->toIso8601String(), 'late' => $c->sla_breached && $c->waiting_since, 'labels' => $c->tags->pluck('name'), 'summary' => $c->summary, 'snoozed' => $c->snoozed_until ? waktu($c->snoozed_until) : null, 'sentiment' => $c->sentiment, 'kind' => $c->kind];
    }

    private function message(Message $m): array
    {
        $p = $m->payload ?? [];

        return ['id' => $m->id, 'dir' => $m->direction, 'by' => $m->sender_type, 'who' => $m->user?->name ?? ['bot' => 'Bot', 'ai' => 'Agen AI', 'system' => 'Sistem'][$m->sender_type] ?? null, 'type' => $m->type, 'text' => $m->type === 'text' || $m->body ? $m->body : null,
            'files' => collect($m->attachments ?? [])->map(fn ($a) => ['type' => $a['type'] ?? 'file', 'url' => isset($a['path']) ? asset('storage/'.$a['path']) : null, 'name' => $a['name'] ?? 'Berkas', 'size' => isset($a['size']) ? round($a['size'] / 1024).' KB' : null, 'error' => $a['error'] ?? null]),
            'options' => collect($p['buttons'] ?? $p['list']['rows'] ?? [])->pluck('title'), 'location' => $p['location'] ?? null, 'products' => $p['products'] ?? null, 'url_button' => $p['url_button'] ?? null, 'sources' => $p['sources'] ?? null, 'private' => ! empty($p['private_reply']), 'cards' => $p['cards'] ?? null, 'author' => $p['author']['name'] ?? null, 'auto_text' => ! empty($p['transcribed']), 'form' => $p['wa_form']['cta'] ?? null,
            'reply' => $m->replyTo ? ['who' => $m->replyTo->direction === 'in' ? 'Pelanggan' : ($m->replyTo->user?->name ?? 'Kami'), 'text' => $m->replyTo->preview()] : null, 'reactions' => collect($m->reactions ?? [])->values(),
            'status' => $m->status, 'error' => $m->error, 'sim' => $m->is_simulated, 'campaign' => (bool) $m->campaign_id, 'at' => waktu($m->scheduled_at && $m->status === 'scheduled' ? $m->scheduled_at : $m->created_at, 'H:i'), 'day' => waktu($m->created_at, 'l, j F Y'), 'when' => $m->status === 'scheduled' ? waktu($m->scheduled_at) : null];
    }

    private function markRead(Conversation $c): void
    {
        $last = $c->messages()->where('direction', 'in')->latest('id')->first();
        $c->update(['unread_count' => 0]);
        if ($last && ! $c->channel->is_demo && ! empty($c->channel->def()['read'])) {
            [$ws, $cid, $mid] = [$c->workspace_id, $c->id, $last->id];
            defer(fn () => Tenant::run($ws, function () use ($cid, $mid) {
                try {
                    $c = Conversation::find($cid);
                    $c->channel->driver()->markRead(Message::find($mid), $c);
                } catch (\Throwable) {
                    // Tanda baca tidak penting; jangan ganggu agen.
                }
            }))->always();
        }
    }

    private function find(Request $r, int $id): Conversation
    {
        return Conversation::visibleTo($r->user())->with('contact.company', 'contact.stage', 'contact.tier', 'contact.tags', 'contact.identities', 'channel', 'assignee', 'tags')->findOrFail($id);
    }

    public function show(Request $r, int $conversation)
    {
        $c = $this->find($r, $conversation);
        if ($c->unread_count) {
            $this->markRead($c);
        }
        $k = $c->contact;
        $def = $c->channel->def();
        $q = $c->messages()->with('user', 'replyTo.user');
        if ($before = $r->integer('before')) {
            return ['messages' => $q->where('id', '<', $before)->latest('id')->limit(50)->get()->reverse()->values()->map(fn ($m) => $this->message($m))];
        }
        $visitor = $c->channel->type === 'webchat' ? WidgetVisitor::where('conversation_id', $c->id)->latest('id')->first() : null;

        return ['messages' => $q->latest('id')->limit(80)->get()->reverse()->values()->map(fn ($m) => $this->message($m)), 'c' => $this->state($c) + [
            'name' => $k->name, 'subject' => $c->subject, 'channel' => $c->channel->name, 'type' => $c->channel->type, 'demo' => $c->channel->is_demo && $c->channel->type !== 'webchat', 'channel_error' => $c->channel->status === 'error' ? $c->channel->status_note : null, 'typing' => null,
            'can' => ['templates' => ! empty($def['templates']), 'file' => ! empty($def['file']), 'buttons' => $c->kind === 'dm' ? (int) ($def['buttons'] ?? 0) : 0, 'private_reply' => $c->kind === 'comment' && ! empty($def['comments']), 'hide' => $c->kind === 'comment', 'human' => ! empty($def['human_agent'])],
            'templates' => ! empty($def['templates']) ? MessageTemplate::where('channel_id', $c->channel_id)->where('status', 'APPROVED')->get()->map(fn ($t) => ['id' => $t->id, 'name' => $t->name, 'body' => $t->body, 'vars' => $t->variableCount(), 'examples' => $t->examples]) : [],
            'forms' => $c->channel->type === 'whatsapp' && $c->kind === 'dm' ? \App\Models\WaForm::where('channel_id', $c->channel_id)->where('status', 'PUBLISHED')->get(['id', 'name', 'body', 'cta']) : [], 'can_transcribe' => \App\Ai\Transcriber::on(),
            'referral' => $c->referral ?? $k->referral, 'visitor' => $visitor ? ['page' => $visitor->page_title ?: $visitor->page_url, 'url' => $visitor->page_url, 'visits' => $visitor->visits, 'pages' => array_slice(array_reverse($visitor->pages ?? []), 0, 5), 'online' => $visitor->last_seen_at?->gt(now()->subSeconds(30))] : null,
            'contact' => ['id' => $k->id, 'name' => $k->name, 'hue' => crc32($k->name) % 360, 'initials' => User::initialsOf($k->name), 'phone' => $k->shownPhone(), 'email' => $k->shownEmail(), 'city' => $k->city, 'address' => $k->address, 'company' => $k->company?->name, 'stage_id' => $k->lifecycle_stage_id, 'owner_id' => $k->owner_id, 'score' => $k->score, 'points' => $k->points, 'tier' => $k->tier?->name,
                'orders' => $k->orders_count, 'spent' => $k->orders_total, 'source' => $k->source ? sumber($k->source) : null, 'tags' => $k->tags->map(fn ($t) => ['name' => $t->name, 'color' => $t->color]), 'opted_out' => (bool) $k->opted_out_at, 'blocked' => (bool) $k->blocked_at, 'url' => route('contacts.show', $k), 'channels' => $k->identities->pluck('channel_type')->unique()->values()],
            'deals' => izin('deals.view') ? Deal::where('contact_id', $k->id)->with('stage')->latest('id')->limit(4)->get()->map(fn ($d) => ['title' => $d->title, 'value' => $d->value, 'stage' => $d->status === 'open' ? $d->stage?->name : ($d->status === 'won' ? 'Menang' : 'Kalah'), 'url' => route('deals.show', $d)]) : [],
            'orders' => izin('commerce.view') ? Order::where('contact_id', $k->id)->latest('id')->limit(4)->get()->map(fn ($o) => ['number' => $o->number, 'total' => $o->total, 'status' => Order::STATUSES[$o->status], 'paid' => $o->payment_status === 'paid', 'url' => route('orders.show', $o)]) : [],
            'tickets' => izin('tickets.view') ? Ticket::where('contact_id', $k->id)->latest('id')->limit(4)->get()->map(fn ($t) => ['number' => $t->number, 'subject' => $t->subject, 'status' => Ticket::STATUSES[$t->status], 'url' => route('tickets.show', $t)]) : [],
            'past' => Conversation::visibleTo($r->user())->where('contact_id', $k->id)->where('id', '!=', $c->id)->with('channel')->latest('last_message_at')->limit(5)->get()->map(fn ($x) => ['id' => $x->id, 'type' => $x->channel->type, 'preview' => $x->last_preview, 'at' => waktu($x->last_message_at, 'j M Y')]),
            'actions' => AiAction::where('conversation_id', $c->id)->where('status', 'pending')->get()->map(fn ($a) => ['id' => $a->id, 'label' => \App\Ai\Toolbox::all()[$a->tool][0] ?? $a->tool, 'args' => collect($a->args)->map(fn ($v, $n) => $n.': '.(is_scalar($v) ? $v : json_encode($v, JSON_UNESCAPED_UNICODE)))->implode(', ')]),
            'approve' => izin('ai.approve'), 'followers' => $c->participants()->pluck('name'),
        ]];
    }

    public function send(Request $r, int $conversation)
    {
        $c = $this->find($r, $conversation);
        $d = $r->validate([
            'mode' => 'required|in:reply,note,private,template,form', 'form_id' => 'nullable|integer', 'body' => 'nullable|string|max:20000', 'attachments' => 'array|max:10', 'attachments.*.path' => 'required|string', 'reply_to_id' => 'nullable|integer',
            'options' => 'array|max:10', 'options.*' => 'string|max:24', 'scheduled_at' => 'nullable|date', 'template_id' => 'nullable|integer', 'vars' => 'array', 'vars.*' => 'nullable|string|max:500',
        ], ['options.*.max' => 'Tulisan tombol maksimal 24 huruf.']);
        $u = $r->user();
        $files = $this->files($d['attachments'] ?? []);
        $body = trim((string) ($d['body'] ?? ''));

        if ($d['mode'] === 'note') {
            abort_if($body === '' && ! $files, 422, 'Catatan masih kosong.');
            $m = $c->messages()->create(['channel_id' => $c->channel_id, 'direction' => 'note', 'sender_type' => 'user', 'user_id' => $u->id, 'body' => $body, 'attachments' => $files ?: null, 'type' => $files[0]['type'] ?? 'text', 'status' => 'sent']);
            foreach (Tenant::get()->activeUsers()->get() as $x) {
                $first = explode(' ', $x->name)[0];
                if ($x->id !== $u->id && preg_match('/@('.preg_quote(str_replace(' ', '.', $x->name), '/').'|'.preg_quote($first, '/').')\b/iu', $body)) {
                    $c->participants()->syncWithoutDetaching([$x->id]);
                    Notifier::send($x, $u->name.' menyebut Anda', $m->preview(), route('inbox', ['c' => $c->id]));
                }
            }

            return ['messages' => [$this->message($m->load('user'))], 'c' => $this->state($c)];
        }
        if ($d['mode'] === 'form') {
            $form = \App\Models\WaForm::findOrFail($d['form_id'] ?? 0);
            $c->assignee_id || Router::assign($c, $u->id, 'membalas');
            $m = \App\Omni\WaForms::send($c->fresh(['channel', 'contact']), $form, ['user_id' => $u->id, 'sender_type' => 'user'], \App\Support\Template::render($body ?: $form->body, ['contact' => $c->contact, 'conversation' => $c, 'user' => $u]));

            return ['messages' => [$this->message($m->load('user', 'replyTo'))], 'c' => $this->state($this->find($r, $c->id))];
        }
        if ($d['mode'] === 'template') {
            $t = MessageTemplate::where('status', 'APPROVED')->findOrFail($d['template_id'] ?? 0);
            $vars = array_map('strval', $d['vars'] ?? []);
            abort_if(count(array_filter($vars, fn ($v) => trim($v) !== '')) < $t->variableCount(), 422, 'Semua isian template wajib diisi.');
            $data = $t->message($vars);
        } else {
            abort_if($body === '' && ! $files, 422, 'Pesan masih kosong.');
            if ($c->channel->type === 'email' && $u->signature) {
                $body .= "\n\n".$u->signature;
            }
            $data = ['body' => $body, 'attachments' => $files, 'reply_to_id' => $c->messages()->whereKey($d['reply_to_id'] ?? 0)->value('id')];
            $opts = array_values(array_filter(array_map('trim', $d['options'] ?? [])));
            if ($opts) {
                $rows = array_map(fn ($o, $i) => ['id' => 'opt'.($i + 1), 'title' => $o], $opts, array_keys($opts));
                $max = (int) ($c->channel->def()['buttons'] ?? 0);
                $data['payload'] = count($rows) > max(3, $max) && ! empty($c->channel->def()['list']) ? ['list' => ['button' => 'Pilih', 'rows' => $rows]] : ['buttons' => $rows];
                $data['type'] = 'text';
            }
            if ($d['mode'] === 'private') {
                $data['payload'] = ['private_reply' => true];
            }
        }
        $at = dari_lokal($d['scheduled_at'] ?? null);
        abort_if($at && $at->isPast(), 422, 'Waktu kirim sudah lewat.');
        if (! $c->assignee_id && ! $at) {
            Router::assign($c, $u->id, 'membalas');
        }
        if ($c->status !== 'open') {
            Conversations::reopen($c);
        }
        $m = Outbound::send($c->fresh(['channel', 'contact']), $data, ['user_id' => $u->id, 'sender_type' => 'user', 'scheduled_at' => $at]);

        return ['messages' => [$this->message($m->load('user', 'replyTo'))], 'c' => $this->state($this->find($r, $c->id))];
    }

    /** Hanya berkas yang benar-benar diunggah di ruang kerja ini yang boleh dikirim. */
    private function files(array $in): array
    {
        $prefix = 'media/'.Tenant::id().'/';

        return collect($in)->filter(fn ($a) => str_starts_with($a['path'], $prefix) && ! str_contains($a['path'], '..') && \Storage::disk('public')->exists($a['path']))->map(function ($a) {
            $ext = pathinfo($a['path'], PATHINFO_EXTENSION);

            return ['type' => Media::kind($ext), 'path' => $a['path'], 'name' => mb_substr((string) ($a['name'] ?? basename($a['path'])), 0, 150), 'mime' => Media::TYPES[$ext] ?? 'application/octet-stream', 'size' => \Storage::disk('public')->size($a['path'])];
        })->values()->all();
    }

    public function upload(Request $r)
    {
        $r->validate(['file' => 'required|file|max:25600'], ['file.max' => 'Ukuran berkas maksimal 25 MB.']);
        $a = Media::upload($r->file('file'), Tenant::id());

        return $a + ['url' => asset('storage/'.$a['path'])];
    }

    public function act(Request $r, int $conversation)
    {
        $c = $this->find($r, $conversation);
        $type = (string) $r->input('type');
        $v = $r->input('value');
        $u = $r->user();
        $text = null;
        $next = false;
        $before = $c->messages()->max('id');
        switch ($type) {
            case 'assign':
                abort_unless((int) $v === $u->id || izin('inbox.assign'), 403, 'Peran Anda tidak boleh menugaskan ke orang lain.');
                abort_if($v && ! $this->people()->has((int) $v), 422, 'Orang ini bukan anggota aktif.');
                Router::assign($c, $v ? (int) $v : null, 'oleh '.$u->name);
                $text = $v ? 'Ditugaskan ke '.$this->people()[(int) $v] : 'Dikembalikan ke antrean';
                break;
            case 'team':
                abort_unless(izin('inbox.assign'), 403);
                $c->update(['team_id' => $v ? Team::findOrFail($v)->id : null, 'assignee_id' => null]);
                Router::system($c, 'Dipindahkan ke '.($v ? 'tim '.Team::find($v)->name : 'semua tim').' oleh '.$u->name);
                Router::assignAutomatically($c->fresh());
                break;
            case 'resolve':
                Conversations::resolve($c, ['closing_category' => mb_substr((string) $r->input('closing_category'), 0, 190) ?: null, 'closing_note' => mb_substr((string) $r->input('closing_note'), 0, 2000) ?: null]);
                [$text, $next] = ['Percakapan selesai', true];
                break;
            case 'reopen':
                Conversations::reopen($c);
                break;
            case 'snooze':
                $at = is_numeric($v) ? now()->addMinutes((int) $v) : ($v === 'besok' ? now(tz())->addDay()->setTime(9, 0)->utc() : dari_lokal($v));
                abort_if(! $at || $at->isPast(), 422, 'Pilih waktu yang akan datang.');
                $c->update(['status' => 'snoozed', 'snoozed_until' => $at]);
                Router::system($c, 'Ditunda sampai '.waktu($at));
                [$text, $next] = ['Ditunda sampai '.waktu($at, 'j M H:i'), true];
                break;
            case 'priority':
                abort_unless(isset(Conversation::PRIORITIES[$v]), 422);
                $c->update(['priority' => $v]);
                break;
            case 'label':
                $c->tags->contains('name', $v) ? $c->removeTag((string) $v) : $c->addTag((string) $v);
                break;
            case 'tag':
                $had = $c->contact->tags->contains('name', $v);
                $had ? $c->contact->removeTag((string) $v) : Actions::run('add_tag', (string) $v, ['contact' => $c->contact, 'conversation' => $c]);
                $text = $had ? 'Label kontak dilepas' : 'Label kontak dipasang';
                break;
            case 'bot':
                $c->update(['bot_active' => (bool) $v, 'bot_state' => null] + ($v ? ['assignee_id' => null] : []));
                Router::system($c, $v ? 'Diserahkan kembali ke bot oleh '.$u->name : $u->name.' mengambil alih dari bot');
                if (! $v && ! $c->assignee_id) {
                    Router::assign($c, $u->id, 'mengambil alih');
                }
                break;
            case 'unread':
                $c->update(['unread_count' => max(1, $c->unread_count)]);
                $text = 'Ditandai belum dibaca';
                break;
            case 'follow':
                $on = $c->participants()->where('users.id', $u->id)->exists();
                $on ? $c->participants()->detach($u->id) : $c->participants()->attach($u->id);
                $text = $on ? 'Berhenti mengikuti' : 'Anda mengikuti percakapan ini';
                break;
            case 'contact':
                abort_unless(izin('contacts.edit'), 403, 'Peran Anda tidak boleh mengubah kontak.');
                $f = (string) $r->input('field');
                $rules = ['name' => 'required|string|max:150', 'phone' => 'nullable|string|max:30', 'email' => 'nullable|email|max:190', 'city' => 'nullable|string|max:100', 'address' => 'nullable|string|max:1000'];
                if ($f === 'stage') {
                    Actions::setLifecycle($c->contact, (int) $v);
                } else {
                    abort_unless(isset($rules[$f]), 422);
                    $c->contact->update([$f => $r->validate(['value' => $rules[$f]])['value']]);
                }
                break;
            case 'block':
                abort_unless(izin('contacts.edit'), 403);
                $c->contact->update(['blocked_at' => $c->contact->blocked_at ? null : now()]);
                Audit::log('contact.block', $c->contact, $c->contact->blocked_at ? 'Memblokir '.$c->contact->name : 'Membuka blokir '.$c->contact->name);
                $text = $c->contact->blocked_at ? 'Kontak diblokir. Pesannya tidak masuk inbox lagi.' : 'Blokir dibuka';
                break;
            case 'transcribe':
                $m = $c->messages()->findOrFail((int) $v);
                try {
                    $text = \App\Omni\Transcripts::write($m, true) ? 'Pesan suara sudah ditulis' : 'Tidak ada suara yang bisa dibaca';
                } catch (ChannelException $e) {
                    abort(422, $e->getMessage());
                }
                $before = $m->id - 1;
                break;
            case 'survey':
                $text = Actions::run('send_survey', $v, ['contact' => $c->contact, 'conversation' => $c]);
                break;
            case 'hide':
                try {
                    $c->channel->is_demo || $c->channel->driver()->hideComment($c, (bool) $v);
                } catch (ChannelException $e) {
                    abort(422, $e->getMessage());
                }
                Router::system($c, $v ? 'Komentar disembunyikan' : 'Komentar ditampilkan lagi');
                $text = $c->channel->is_demo ? 'Kanal demo: komentar hanya ditandai di sini' : 'Selesai';
                break;
            case 'merge':
                $to = Contact::findOrFail((int) $v);
                abort_unless(izin('contacts.delete') && $to->id !== $c->contact_id, 403);
                app(ContactController::class)->join($to, $c->contact);
                $text = 'Kontak digabung ke '.$to->name;
                break;
            default:
                abort(422, 'Aksi tidak dikenal.');
        }
        $c = $this->find($r, $c->id);

        return ['c' => $this->state($c), 'text' => $text, 'next' => $next, 'messages' => $c->messages()->with('user')->where('id', '>', $before)->get()->map(fn ($m) => $this->message($m))];
    }

    public function bulk(Request $r)
    {
        $d = $r->validate(['ids' => 'required|array|max:200', 'ids.*' => 'integer', 'type' => 'required|in:resolve,assign,label,priority,unread', 'value' => 'nullable|string|max:100']);
        abort_if($d['type'] === 'assign' && (int) $d['value'] !== $r->user()->id && ! izin('inbox.assign'), 403, 'Peran Anda tidak boleh menugaskan ke orang lain.');
        $rows = Conversation::visibleTo($r->user())->with('contact', 'channel')->whereIn('id', $d['ids'])->get();
        foreach ($rows as $c) {
            match ($d['type']) {
                'resolve' => Conversations::resolve($c),
                'assign' => $this->people()->has((int) $d['value']) ? Router::assign($c, (int) $d['value'], 'oleh '.$r->user()->name) : null,
                'label' => $c->addTag((string) $d['value']),
                'priority' => isset(Conversation::PRIORITIES[$d['value']]) ? $c->update(['priority' => $d['value']]) : null,
                'unread' => $c->update(['unread_count' => max(1, $c->unread_count)]),
            };
        }

        return $this->done($rows->count().' percakapan diperbarui');
    }

    public function macro(Request $r, int $conversation, Macro $macro)
    {
        $c = $this->find($r, $conversation);
        $ran = [];
        foreach ($macro->actions as $a) {
            $ran[] = Actions::run($a['type'], $a['value'] ?? null, ['contact' => $c->contact, 'conversation' => $c->fresh(['contact', 'channel']), 'user' => $r->user(), 'sender_type' => 'bot']);
        }

        return ['text' => $macro->name.': '.implode(', ', $ran)];
    }

    public function assist(Request $r, int $conversation)
    {
        $c = $this->find($r, $conversation);

        return $this->ai(fn () => match ($r->input('kind')) {
            'suggest' => Assist::suggest($c), 'summary' => ['text' => Assist::summarize($c)], 'review' => ['text' => 'Nilai '.Assist::review($c)->total],
            default => abort(422),
        });
    }

    public function rewrite(Request $r)
    {
        $d = $r->validate(['text' => 'required|string|max:5000', 'mode' => 'required|in:perbaiki,ramah,formal,singkat,inggris,indonesia']);
        abort_unless(Llm::ready(), 422, 'Fitur ini butuh kunci AI. Isi di menu Agen AI.');

        return $this->ai(fn () => ['text' => Assist::rewrite($d['text'], $d['mode'])]);
    }

    private function ai(\Closure $fn)
    {
        try {
            return $fn();
        } catch (\Symfony\Component\HttpKernel\Exception\HttpExceptionInterface $e) {
            throw $e;
        } catch (\Throwable $e) {
            report($e);
            abort(422, 'Layanan AI gagal menjawab: '.\Str::limit($e->getMessage(), 160));
        }
    }

    public function react(Request $r, int $conversation)
    {
        $c = $this->find($r, $conversation);
        $m = $c->messages()->findOrFail($r->integer('message_id'));
        $e = mb_substr((string) $r->input('emoji'), 0, 8);
        $all = $m->reactions ?? [];
        $mine = 'us';
        $same = ($all[$mine] ?? null) === $e;
        $same ? $all = array_diff_key($all, [$mine => 1]) : $all[$mine] = $e;
        $m->update(['reactions' => $all ?: null]);
        if (! $c->channel->is_demo) {
            try {
                $c->channel->driver()->react($m, $c, $same ? null : $e);
            } catch (\Throwable $x) {
                report($x);
            }
        }

        return ['reactions' => array_values($all)];
    }

    public function make(Request $r, int $conversation)
    {
        $c = $this->find($r, $conversation);
        $d = $r->validate(['type' => 'required|in:task,deal,ticket,order', 'title' => 'nullable|string|max:190', 'value' => 'nullable|numeric|min:0', 'due_at' => 'nullable|date', 'priority' => 'nullable|string', 'items' => 'array', 'items.*.id' => 'nullable|integer', 'items.*.qty' => 'nullable|numeric|min:1', 'address' => 'nullable|string|max:1000', 'pay' => 'nullable|boolean']);
        if ($d['type'] !== 'order' && trim((string) ($d['title'] ?? '')) === '') {
            abort(422, 'Judul wajib diisi.');
        }
        switch ($d['type']) {
            case 'task':
                Task::create(['title' => $d['title'], 'user_id' => $r->user()->id, 'created_by' => $r->user()->id, 'contact_id' => $c->contact_id, 'due_at' => dari_lokal($d['due_at'] ?? null) ?? now()->addDay(), 'remind_minutes' => 30]);
                $t = 'Tugas dibuat';
                break;
            case 'deal':
                abort_unless(izin('deals.edit'), 403, 'Peran Anda tidak boleh membuat deal.');
                Deals::create(['title' => $d['title'], 'value' => $d['value'] ?? 0, 'contact_id' => $c->contact_id, 'conversation_id' => $c->id, 'owner_id' => $r->user()->id, 'source' => $c->contact->source]);
                $t = 'Deal dibuat';
                break;
            case 'ticket':
                abort_unless(izin('tickets.view'), 403);
                $k = Tickets::create(['subject' => $d['title'], 'priority' => isset(Conversation::PRIORITIES[$d['priority'] ?? '']) ? $d['priority'] : 'normal', 'contact_id' => $c->contact_id, 'conversation_id' => $c->id, 'assignee_id' => $r->user()->id, 'source' => 'chat']);
                $t = 'Tiket '.$k->number.' dibuat';
                break;
            default:
                abort_unless(izin('commerce.edit'), 403, 'Peran Anda tidak boleh membuat pesanan.');
                $items = collect($d['items'] ?? [])->filter(fn ($i) => ! empty($i['id']))->map(function ($i) {
                    [$p, $v] = \App\Services\Catalog::byKey($i['id']);

                    return ['product_id' => $p?->id, 'variant_id' => $v?->id, 'qty' => $i['qty'] ?? 1];
                })->filter(fn ($i) => $i['product_id'])->values()->all();
                abort_unless($items, 422, 'Pilih minimal satu produk.');
                $o = Orders::create($c->contact, $items, ['conversation_id' => $c->id, 'user_id' => $r->user()->id, 'source' => $c->channel->type, 'ship_address' => $d['address'] ?? null]);
                Outbound::send($c, ['body' => "Pesanan {$o->number} sudah kami buat.\nTotal: ".rupiah($o->total)."\n\nLihat rincian dan bayar di sini:\n".$o->url()], ['user_id' => $r->user()->id]);
                $t = 'Pesanan '.$o->number.' dibuat dan tautannya dikirim';
        }

        return ['text' => $t];
    }

    public function retry(Request $r, Message $message)
    {
        $this->find($r, $message->conversation_id);
        abort_unless($message->status === 'failed', 422, 'Pesan ini tidak gagal.');
        $message->update(['error' => null]);
        Outbound::deliver($message);

        return ['message' => $this->message($message->fresh(['user', 'replyTo']))];
    }

    public function cancel(Request $r, Message $message)
    {
        $this->find($r, $message->conversation_id);
        abort_unless($message->status === 'scheduled', 422, 'Hanya pesan terjadwal yang bisa dibatalkan.');
        $message->delete();

        return $this->done('Dibatalkan');
    }

    public function compose(Request $r)
    {
        $d = $r->validate(['channel_id' => ['required', $this->own('channels')], 'contact_id' => ['nullable', $this->own('contacts')], 'name' => 'nullable|string|max:150', 'phone' => 'nullable|string|max:30', 'email' => 'nullable|email', 'body' => 'nullable|string|max:5000']);
        $ch = Channel::findOrFail($d['channel_id']);
        $k = ! empty($d['contact_id']) ? Contact::find($d['contact_id']) : null;
        if (! $k) {
            $phone = \App\Support\Phone::normalize($d['phone'] ?? null);
            abort_unless($phone || ! empty($d['email']), 422, 'Isi nomor HP atau email.');
            $k = Contact::where(fn ($q) => $phone ? $q->where('phone', $phone) : $q->where('email', mb_strtolower($d['email'])))->first()
                ?? Contact::create(['name' => $d['name'] ?: ($phone ? '+'.$phone : $d['email']), 'phone' => $phone, 'email' => $d['email'] ?? null, 'source' => 'manual', 'owner_id' => $r->user()->id]);
        }
        $c = Outbound::conversationFor($k, $ch);
        abort_unless($c, 422, 'Kontak ini tidak punya alamat di kanal '.$ch->name.'.');
        $c->update(['status' => 'open']);
        Router::assign($c, $r->user()->id, 'memulai chat');
        if (trim((string) ($d['body'] ?? '')) !== '') {
            Outbound::send($c->fresh(['channel', 'contact']), ['body' => $d['body']], ['user_id' => $r->user()->id]);
        }

        return $r->expectsJson() ? ['id' => $c->id] : redirect()->route('inbox', ['c' => $c->id]);
    }

    public function saveView(Request $r)
    {
        $d = $r->validate(['name' => 'required|string|max:60', 'filters' => 'required|array']);

        return SavedView::create(['entity' => 'inbox', 'user_id' => $r->user()->id, 'name' => $d['name'], 'filters' => array_intersect_key(array_filter($d['filters']), array_flip(['view', 'channel', 'team', 'label', 'assignee', 'priority', 'kind', 'sort', 'q']))])->only('id', 'name', 'filters');
    }

    public function deleteView(Request $r, SavedView $view)
    {
        abort_unless($view->user_id === $r->user()->id, 403);
        $view->delete();

        return $this->done('Tampilan dihapus');
    }

    public function destroy(Request $r, int $conversation)
    {
        $c = $this->find($r, $conversation);
        Audit::log('conversation.delete', $c, 'Menghapus percakapan '.$c->contact->name);
        $c->delete();

        return $r->expectsJson() ? $this->done('Percakapan dihapus') : redirect()->route('inbox')->with('ok', 'Percakapan dihapus');
    }
}
