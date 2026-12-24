<?php

namespace App\Http\Controllers;

use App\Models\Channel;
use App\Models\ContactIdentity;
use App\Models\Conversation;
use App\Omni\Inbound;
use App\Omni\InboundMessage;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/** Berperan sebagai pelanggan di kanal demo, tanpa kunci akses apa pun. */
class SimulatorController extends Controller
{
    public function index()
    {
        return view('inbox.simulator', ['channels' => Channel::where('is_demo', true)->where('type', '!=', 'webchat')->orderBy('name')->get()]);
    }

    private function channel(Request $r): Channel
    {
        return Channel::where('is_demo', true)->where('type', '!=', 'webchat')->findOrFail($r->integer('channel'));
    }

    public function send(Request $r)
    {
        $d = $r->validate(['channel' => 'required|integer', 'who' => 'required|string|max:60', 'name' => 'required|string|max:100', 'phone' => 'nullable|string|max:20', 'text' => 'required|string|max:2000', 'choice' => 'nullable|string|max:100', 'ad' => 'boolean', 'form' => 'nullable|array|max:40', 'form_token' => 'nullable|string|max:40', 'kind' => 'nullable|in:dm,comment']);
        $ch = $this->channel($r);
        $byPhone = in_array($ch->type, ['whatsapp', 'fonnte', 'wablas', 'twilio', 'zenziva'], true);
        $id = $byPhone ? (\App\Support\Phone::normalize($d['phone'] ?? '') ?: $d['who']) : ($ch->type === 'email' ? Str::slug($d['name'], '.').'@contoh.test' : $d['who']);
        Inbound::process($ch, [new InboundMessage(userId: $id, externalId: 'sim-'.Str::uuid(), text: $d['text'], payload: ! empty($d['form_token']) ? ['form' => $d['form'] ?? [], 'form_token' => $d['form_token']] : (! empty($d['choice']) ? ['choice' => ['id' => $d['choice'], 'title' => $d['text']]] : []), name: $d['name'], phone: $byPhone ? $id : null, email: $ch->type === 'email' ? $id : null, at: now(),
            referral: ! empty($d['ad']) ? ['source' => 'ad', 'ad_id' => 'demo-ad-1', 'headline' => 'Promo akhir tahun', 'click_id' => 'demo-'.Str::random(8)] : null)]);

        return $this->done('Terkirim');
    }

    public function messages(Request $r)
    {
        $ch = $this->channel($r);
        $who = (string) $r->query('who');
        $phone = \App\Support\Phone::normalize((string) $r->query('phone'));
        $ids = ContactIdentity::where('channel_id', $ch->id)->whereIn('external_id', array_filter([$who, $phone, Str::slug((string) $r->query('name'), '.').'@contoh.test']))->pluck('id');
        $c = Conversation::where('channel_id', $ch->id)->whereIn('contact_identity_id', $ids)->latest('id')->first();

        return ['conversation' => $c?->id, 'messages' => $c ? $c->messages()->whereIn('direction', ['in', 'out'])->where('status', '!=', 'scheduled')->latest('id')->limit(60)->get()->reverse()->values()->map(fn ($m) => ['id' => $m->id, 'dir' => $m->direction, 'text' => $m->body ?: $m->preview(), 'at' => waktu($m->created_at, 'H:i'),
            'image' => collect($m->attachments ?? [])->where('type', 'image')->map(fn ($a) => isset($a['path']) ? asset('storage/'.$a['path']) : null)->first(), 'options' => collect($m->payload['buttons'] ?? $m->payload['list']['rows'] ?? [])->map(fn ($b) => ['id' => $b['id'] ?? $b['title'], 'title' => $b['title']]),
            'cards' => $m->payload['cards'] ?? null, 'form' => ($w = $m->payload['wa_form'] ?? null) && ($f = \App\Models\WaForm::find($w['id'])) ? ['cta' => $w['cta'], 'token' => $w['token'], 'title' => $f->title, 'intro' => $f->intro, 'fields' => collect($f->fields)->map(fn ($x) => ['choices' => \App\Omni\WaForms::choices($x)] + $x)] : null]) : []];
    }
}
