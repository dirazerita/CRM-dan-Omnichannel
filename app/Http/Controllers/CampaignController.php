<?php

namespace App\Http\Controllers;

use App\Ai\Assist;
use App\Models\Campaign;
use App\Models\Channel;
use App\Models\Contact;
use App\Models\MessageTemplate;
use App\Models\Segment;
use App\Models\Tag;
use App\Omni\ChannelTypes;
use App\Omni\Media;
use App\Services\Campaigns;
use App\Support\Audit;
use App\Support\Tenant;
use Illuminate\Http\Request;

class CampaignController extends Controller
{
    public function index()
    {
        $rows = Campaign::with('channel', 'user')->withCount(['recipients', 'recipients as sent_count' => fn ($q) => $q->whereIn('status', ['sent', 'delivered', 'read']), 'recipients as read_count' => fn ($q) => $q->where('status', 'read'), 'recipients as click_count' => fn ($q) => $q->whereNotNull('clicked_at'), 'recipients as reply_count' => fn ($q) => $q->whereNotNull('replied_at')])->latest('id')->paginate(25);

        return view('campaigns.index', ['rows' => $rows]);
    }

    public function create(Request $r, ?Campaign $campaign = null)
    {
        $c = $campaign?->exists ? $campaign : null;
        abort_if($c && ! in_array($c->status, ['draft', 'scheduled'], true), 422, 'Broadcast ini sudah berjalan.');
        $ids = array_filter(array_map('intval', explode(',', (string) $r->query('kontak'))));
        $channels = Channel::where('is_active', true)->get()->filter(fn ($x) => ! empty(ChannelTypes::get($x->type)) && ! in_array($x->type, ['webchat', 'tiktok_shop', 'shopee', 'lazada', 'google_review'], true))->map(fn ($x) => ['id' => $x->id, 'name' => $x->name.($x->is_demo ? ' (demo)' : ''), 'type' => $x->type, 'templates' => $x->type === 'whatsapp'])->values();

        return view('campaigns.form', ['c' => $c, 'channels' => $channels, 'templates' => MessageTemplate::where(fn ($q) => $q->where('status', 'APPROVED')->orWhere('kind', '!=', 'whatsapp'))->orderBy('name')->get(['id', 'channel_id', 'name', 'body', 'category', 'header_type', 'status']), 'designs' => \App\Models\SitePage::where('type', 'email')->orderBy('name')->pluck('name', 'id'), 'segments' => Segment::orderBy('name')->pluck('name', 'id'), 'tags' => Tag::orderBy('name')->pluck('name', 'id'),
            'data' => ['name' => $c->name ?? '', 'channel_id' => (string) ($c->channel_id ?? $channels->first()['id'] ?? ''), 'fallback_channel_id' => (string) ($c->fallback_channel_id ?? ''), 'message_template_id' => (string) ($c->message_template_id ?? ''), 'audience' => $ids ? 'list' : ($c->audience ?? ($r->query('segmen') ? 'segment' : 'all')), 'segment_id' => (string) ($c->segment_id ?? $r->query('segmen', '')), 'tag_id' => (string) ($c->tag_id ?? ''), 'audience_ids' => $ids ?: ($c->audience_ids ?? []), 'subject' => $c->subject ?? '', 'site_page_id' => (string) ($c->site_page_id ?? $r->query('desain', '')), 'body' => $c->body ?? '', 'body_b' => $c->body_b ?? '', 'split_b' => $c->split_b ?? 0, 'variables' => $c->variables ?? [], 'link_url' => $c->link_url ?? '', 'per_minute' => $c->per_minute ?? 60, 'when' => $c?->scheduled_at ? 'later' : 'now', 'scheduled_at' => $c?->scheduled_at ? $c->scheduled_at->setTimezone(tz())->format('Y-m-d\TH:i') : '']]);
    }

    private function audienceRules(): array
    {
        return ['channel_id' => ['required', $this->own('channels')], 'fallback_channel_id' => ['nullable', $this->own('channels'), 'different:channel_id'], 'message_template_id' => ['nullable', $this->own('message_templates')], 'audience' => 'required|in:all,segment,tag,list', 'segment_id' => ['nullable', 'required_if:audience,segment', $this->own('segments')], 'tag_id' => ['nullable', 'required_if:audience,tag', $this->own('tags')], 'audience_ids' => 'nullable|array|max:20000', 'audience_ids.*' => 'integer', 'per_minute' => 'required|integer|between:1,1000'];
    }

    public function save(Request $r, ?Campaign $campaign = null)
    {
        $d = $r->validate($this->audienceRules() + ['name' => 'required|string|max:190', 'site_page_id' => ['nullable', \Illuminate\Validation\Rule::exists('site_pages', 'id')->where('workspace_id', Tenant::id())->where('type', 'email')], 'subject' => 'nullable|string|max:190', 'body' => 'nullable|string|max:4000', 'body_b' => 'nullable|string|max:4000', 'split_b' => 'nullable|integer|between:0,90', 'variables' => 'nullable|array|max:20', 'variables.*' => 'nullable|string|max:500', 'link_url' => 'nullable|url:http,https|max:500', 'media' => 'nullable|file|max:16384', 'when' => 'required|in:now,later,draft', 'scheduled_at' => 'nullable|required_if:when,later|date'], attributes: ['link_url' => 'tautan', 'scheduled_at' => 'waktu kirim', 'segment_id' => 'segmen', 'tag_id' => 'label']);
        $ch = Channel::findOrFail($d['channel_id']);
        $tpl = MessageTemplate::find($d['message_template_id'] ?? 0);
        abort_if($ch->type === 'whatsapp' && ! $tpl && $d['when'] !== 'draft', 422, 'Broadcast WhatsApp resmi wajib memakai template yang sudah disetujui Meta.');
        $d['site_page_id'] = in_array($ch->type, ['email', 'microsoft365'], true) ? $d['site_page_id'] ?? null : null;
        abort_if($ch->type !== 'whatsapp' && blank($d['body'] ?? null) && ! $tpl && ! $d['site_page_id'], 422, 'Isi pesannya masih kosong.');
        abort_if($tpl && $tpl->channel_id && $tpl->channel_id !== $ch->id && $ch->type === 'whatsapp', 422, 'Template itu milik nomor WhatsApp lain.');
        abort_if($tpl && $ch->type === 'whatsapp' && $d['when'] !== 'draft' && count(array_filter($d['variables'] ?? [], 'filled')) < $tpl->variableCount(), 422, 'Isi semua variabel template dulu.');
        $c = $campaign?->exists ? $campaign : new Campaign(['user_id' => $r->user()->id]);
        abort_if($c->exists && ! in_array($c->status, ['draft', 'scheduled'], true), 422, 'Broadcast ini sudah berjalan.');
        $c->fill(collect($d)->except('media', 'when', 'scheduled_at')->all());
        $c->split_b = filled($d['body_b'] ?? null) && $ch->type !== 'whatsapp' ? (int) ($d['split_b'] ?? 50) : 0;
        $c->variables = array_values($d['variables'] ?? []);
        if ($d['audience'] === 'list') {
            $c->audience_ids = Contact::whereIn('id', $d['audience_ids'] ?? [])->pluck('id')->all();
        }
        if ($r->hasFile('media')) {
            $c->media_path = Media::upload($r->file('media'), Tenant::id())['path'];
        }
        $at = $d['when'] === 'later' ? dari_lokal($d['scheduled_at']) : null;
        abort_if($at && $at->isPast(), 422, 'Waktu kirim sudah lewat.');
        $c->scheduled_at = $at;
        $c->status = $at ? 'scheduled' : 'draft';
        $c->save();
        if ($d['when'] === 'now') {
            $n = Campaigns::launch($c);
            Audit::log('kirim', $c, 'Mengirim broadcast '.$c->name.' ke '.$n.' kontak');

            return redirect()->route('campaigns.show', $c)->with('ok', $n.' pesan masuk antrean kirim');
        }

        return redirect()->route('campaigns.show', $c)->with('ok', $at ? 'Broadcast dijadwalkan '.waktu($at) : 'Draf disimpan');
    }

    public function estimate(Request $r)
    {
        $d = $r->validate(array_map(fn ($x) => is_array($x) ? array_values(array_filter($x, fn ($y) => $y !== 'required_if:audience,segment' && $y !== 'required_if:audience,tag')) : $x, $this->audienceRules()));

        return response()->json(Campaigns::estimate(new Campaign($d)));
    }

    public function write(Request $r)
    {
        $d = $r->validate(['goal' => 'required|string|max:1000']);
        abort_unless(\App\Ai\Llm::ready(), 422, 'Isi kunci AI dulu di menu AI untuk memakai fitur ini.');
        try {
            return response()->json(['text' => trim(Assist::campaignCopy($d['goal']))]);
        } catch (\Throwable $e) {
            report($e);
            abort(422, 'Layanan AI sedang bermasalah. Coba lagi.');
        }
    }

    public function show(Request $r, Campaign $campaign)
    {
        $campaign->load('channel', 'fallbackChannel', 'template', 'segment', 'tag', 'user');

        return view('campaigns.show', ['c' => $campaign, 's' => Campaigns::stats($campaign), 'est' => in_array($campaign->status, ['draft', 'scheduled'], true) ? Campaigns::estimate($campaign) : null, 'ab' => $campaign->split_b ? $campaign->recipients()->selectRaw("variant, count(*) n, sum(case when status = 'read' then 1 else 0 end) dibaca, sum(case when clicked_at is not null then 1 else 0 end) klik, sum(case when replied_at is not null then 1 else 0 end) balas")->groupBy('variant')->orderBy('variant')->get() : collect(),
            'rows' => $campaign->recipients()->with('contact')->when($r->query('status'), fn ($q, $v) => match ($v) {
                'clicked' => $q->whereNotNull('clicked_at'), 'replied' => $q->whereNotNull('replied_at'), default => $q->where('status', $v)
            })->orderBy('id')->paginate(30)->withQueryString()]);
    }

    public function act(Request $r, Campaign $campaign)
    {
        $t = $r->validate(['type' => 'required|in:send,pause,resume,cancel,copy,retarget', 'group' => 'nullable|in:unread,noclick,noreply,failed'])['type'];
        switch ($t) {
            case 'send':
                abort_unless(in_array($campaign->status, ['draft', 'scheduled'], true), 422, 'Broadcast ini sudah berjalan.');
                abort_if($campaign->channel?->type === 'whatsapp' && ! $campaign->template, 422, 'Pilih template dulu.');
                $n = Campaigns::launch($campaign);

                return $this->done($n.' pesan masuk antrean kirim');
            case 'pause':
                abort_unless(in_array($campaign->status, ['sending', 'scheduled'], true), 422);
                $campaign->update(['status' => 'paused']);

                return $this->done('Broadcast dijeda');
            case 'resume':
                abort_unless($campaign->status === 'paused', 422);
                $campaign->update(['status' => $campaign->started_at ? 'sending' : 'scheduled']);

                return $this->done('Broadcast dilanjutkan');
            case 'cancel':
                abort_if(in_array($campaign->status, ['done', 'cancelled'], true), 422);
                $campaign->update(['status' => 'cancelled']);
                $campaign->recipients()->where('status', 'pending')->update(['status' => 'skipped', 'error' => 'Broadcast dibatalkan']);

                return $this->done('Broadcast dibatalkan');
        }
        $new = $campaign->replicate(['status', 'scheduled_at', 'started_at', 'finished_at']);
        $new->fill(['status' => 'draft', 'name' => $campaign->name.($t === 'copy' ? ' (salinan)' : ' (susulan)'), 'user_id' => $r->user()->id]);
        if ($t === 'retarget') {
            $q = $campaign->recipients();
            match ($r->input('group')) {
                'noclick' => $q->whereIn('status', ['sent', 'delivered', 'read'])->whereNull('clicked_at'), 'noreply' => $q->whereIn('status', ['sent', 'delivered', 'read'])->whereNull('replied_at'), 'failed' => $q->where('status', 'failed'), default => $q->whereIn('status', ['sent', 'delivered']),
            };
            $new->fill(['audience' => 'list', 'audience_ids' => $q->pluck('contact_id')->all()]);
        }
        $new->save();

        return redirect()->route('campaigns.edit', $new)->with('ok', 'Draf baru dibuat. Periksa isinya sebelum dikirim.');
    }

    public function destroy(Campaign $campaign)
    {
        abort_if($campaign->status === 'sending', 422, 'Jeda atau batalkan dulu sebelum dihapus.');
        Audit::log('hapus', $campaign, 'Menghapus broadcast '.$campaign->name);
        $campaign->delete();

        return redirect()->route('campaigns.index')->with('ok', 'Broadcast dihapus');
    }
}
