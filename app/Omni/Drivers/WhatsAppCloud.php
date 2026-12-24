<?php

namespace App\Omni\Drivers;

use App\Models\Conversation;
use App\Models\Message;
use App\Models\MessageTemplate;
use App\Omni\ChannelException;
use App\Omni\InboundMessage;
use App\Omni\InboundReaction;
use App\Omni\InboundStatus;
use Carbon\Carbon;
use Illuminate\Support\Facades\Http;

/** WhatsApp Business Cloud API. Dok: developers.facebook.com/documentation/business-messaging/whatsapp */
class WhatsAppCloud extends MetaDriver
{
    public function test(): string
    {
        $this->need('phone_number_id', 'access_token', 'app_secret');
        $r = $this->api()->get($this->channel->cred('phone_number_id'), ['fields' => 'display_phone_number,verified_name,quality_rating']);
        if ($r->failed()) {
            $this->metaFail($r);
        }
        if ($waba = $this->channel->cred('waba_id')) {
            $s = $this->api()->post($waba.'/subscribed_apps');
            if ($s->failed()) {
                $this->metaFail($s);
            }
        }
        $this->channel->putState(['quality' => $r->json('quality_rating'), 'number' => $r->json('display_phone_number')]);

        return 'Terhubung ke '.$r->json('verified_name').' ('.$r->json('display_phone_number').')';
    }

    public function send(Message $m, Conversation $c): ?string
    {
        $this->need('phone_number_id');
        $r = $this->api()->post($this->channel->cred('phone_number_id').'/messages', $this->body($m, $c));
        if ($r->failed()) {
            $this->metaFail($r);
        }

        return $r->json('messages.0.id');
    }

    /** Susun badan permintaan. Dipisah agar bisa diuji. */
    public function body(Message $m, Conversation $c): array
    {
        $id = $c->identity?->external_id ?? $c->contact->phone;
        // Pelanggan dengan username tanpa nomor memakai BSUID, misalnya "ID.1349...".
        $to = preg_match('/^[A-Z]{2}\./', (string) $id) ? ['recipient' => $id] : ['to' => $id];
        $base = ['messaging_product' => 'whatsapp', 'recipient_type' => 'individual', ...$to, 'biz_opaque_callback_data' => $m->uuid];
        if ($m->replyTo?->external_id) {
            $base['context'] = ['message_id' => $m->replyTo->external_id];
        }
        $p = $m->payload ?? [];

        if ($tpl = $p['template'] ?? null) {
            return $base + ['type' => 'template', 'template' => $this->templateBody($tpl)];
        }
        if ($a = $m->attachments[0] ?? null) {
            $type = ['image' => 'image', 'video' => 'video', 'audio' => 'audio', 'sticker' => 'sticker'][$a['type'] ?? 'file'] ?? 'document';
            $media = ['link' => $this->publicUrl($a)];
            if ($m->body && in_array($type, ['image', 'video', 'document'], true)) {
                $media['caption'] = $m->body;
            }
            if ($type === 'document') {
                $media['filename'] = $a['name'] ?? 'berkas';
            }

            return $base + ['type' => $type, $type => $media];
        }
        if ($loc = $p['location'] ?? null) {
            return $base + ['type' => 'location', 'location' => ['latitude' => $loc['lat'], 'longitude' => $loc['lng'], 'name' => $loc['name'] ?? '', 'address' => $loc['address'] ?? '']];
        }
        if (($prod = $p['product'] ?? null) && $this->channel->cred('catalog_id') && ! empty($prod['retailer_id'])) {
            return $base + ['type' => 'interactive', 'interactive' => ['type' => 'product', 'body' => ['text' => $m->body ?: $prod['name']],
                'action' => ['catalog_id' => $this->channel->cred('catalog_id'), 'product_retailer_id' => $prod['retailer_id']]]];
        }
        if (! empty($p['ask_call'])) {
            return $base + ['type' => 'interactive', 'interactive' => ['type' => 'call_permission_request', 'action' => ['name' => 'call_permission_request'], 'body' => ['text' => $m->body]]];
        }
        if (! empty($p['ask_location'])) {
            return $base + ['type' => 'interactive', 'interactive' => ['type' => 'location_request_message', 'body' => ['text' => $m->body], 'action' => ['name' => 'send_location']]];
        }
        if ($u = $p['url_button'] ?? null) {
            return $base + ['type' => 'interactive', 'interactive' => ['type' => 'cta_url', 'body' => ['text' => $m->body],
                'action' => ['name' => 'cta_url', 'parameters' => ['display_text' => mb_substr($u['title'], 0, 20), 'url' => $u['url']]]]];
        }
        $options = $this->options($m);
        if ($options && count($options) <= 3 && empty($p['list'])) {
            return $base + ['type' => 'interactive', 'interactive' => ['type' => 'button', 'body' => ['text' => $m->body],
                'action' => ['buttons' => array_map(fn ($o) => ['type' => 'reply', 'reply' => ['id' => mb_substr($o[0], 0, 256), 'title' => mb_substr($o[1], 0, 20)]], $options)]]];
        }
        if ($options && count($options) <= 10) {
            return $base + ['type' => 'interactive', 'interactive' => ['type' => 'list', 'body' => ['text' => $m->body],
                'action' => ['button' => mb_substr($p['list']['button'] ?? 'Pilih', 0, 20), 'sections' => [['title' => mb_substr($p['list']['title'] ?? 'Pilihan', 0, 24),
                    'rows' => array_map(fn ($o) => array_filter(['id' => mb_substr($o[0], 0, 200), 'title' => mb_substr($o[1], 0, 24), 'description' => mb_substr($o[2], 0, 72)]), $options)]]]]];
        }

        return $base + ['type' => 'text', 'text' => ['body' => mb_substr($this->textWithOptions($m), 0, 4096), 'preview_url' => true]];
    }

    private function templateBody(array $tpl): array
    {
        $components = [];
        if (! empty($tpl['header_media'])) {
            $kind = strtolower($tpl['header_type'] ?? 'image');
            $components[] = ['type' => 'header', 'parameters' => [['type' => $kind, $kind => ['link' => $tpl['header_media']]]]];
        }
        if (! empty($tpl['vars'])) {
            $components[] = ['type' => 'body', 'parameters' => array_map(fn ($v) => ['type' => 'text', 'text' => (string) ($v === '' || $v === null ? '-' : $v)], array_values($tpl['vars']))];
        }
        foreach ($tpl['button_urls'] ?? [] as $i => $suffix) {
            $components[] = ['type' => 'button', 'sub_type' => 'url', 'index' => (string) $i, 'parameters' => [['type' => 'text', 'text' => $suffix]]];
        }

        return ['name' => $tpl['name'], 'language' => ['code' => $tpl['language'] ?? 'id']] + ($components ? ['components' => $components] : []);
    }

    public function markRead(Message $m, Conversation $c): void
    {
        if ($m->external_id) {
            $this->api()->post($this->channel->cred('phone_number_id').'/messages', ['messaging_product' => 'whatsapp', 'status' => 'read', 'message_id' => $m->external_id]);
        }
    }

    public function react(Message $m, Conversation $c, ?string $emoji): void
    {
        $id = $c->identity?->external_id;
        $r = $this->api()->post($this->channel->cred('phone_number_id').'/messages', ['messaging_product' => 'whatsapp', 'to' => $id, 'type' => 'reaction', 'reaction' => ['message_id' => $m->external_id, 'emoji' => (string) $emoji]]);
        if ($r->failed()) {
            $this->metaFail($r);
        }
    }

    public function download(array $a): ?array
    {
        $url = $a['url'] ?? null;
        if (! empty($a['media_id'])) {
            $url = $this->api()->get($a['media_id'], ['phone_number_id' => $this->channel->cred('phone_number_id')])->json('url') ?? $url;
        }
        // Token hanya dikirim ke alamat milik Meta.
        if (! $url || ! preg_match('/(^|\.)(fbsbx\.com|facebook\.com|fbcdn\.net|whatsapp\.net)$/', (string) parse_url($url, PHP_URL_HOST))) {
            return null;
        }
        $r = Http::withToken($this->channel->cred('access_token'))->timeout(60)->get($url);

        return $r->successful() ? [$r->body(), $r->header('Content-Type')] : null;
    }

    public function parse(array $payload): iterable
    {
        foreach ($payload['entry'] ?? [] as $entry) {
            foreach ($entry['changes'] ?? [] as $change) {
                $v = $change['value'] ?? [];
                $field = $change['field'] ?? 'messages';
                if (str_starts_with($field, 'message_template')) {
                    $this->templateChange($field, $v);

                    continue;
                }
                $mine = $v['metadata']['phone_number_id'] ?? null;
                if ($mine && $mine !== $this->channel->cred('phone_number_id')) {
                    continue;
                }
                if ($field === 'calls') {
                    \App\Voice\WhatsAppCalls::event($this->channel, $v);

                    continue;
                }
                foreach ($v['message_echoes'] ?? [] as $msg) {
                    if (in_array($msg['type'] ?? '', ['revoke', 'edit'], true)) {
                        continue;
                    }
                    yield $this->message($msg, [], $msg['to'] ?? $msg['to_user_id'] ?? '', true);
                }
                foreach ($v['messages'] ?? [] as $i => $msg) {
                    $contact = collect($v['contacts'] ?? [])->first(fn ($c) => ($c['wa_id'] ?? null) === ($msg['from'] ?? '-') || ($c['user_id'] ?? null) === ($msg['from_user_id'] ?? '-')) ?? $v['contacts'][$i] ?? [];
                    $user = $msg['from'] ?? $msg['from_user_id'] ?? '';
                    if (($msg['type'] ?? '') === 'reaction') {
                        yield new InboundReaction($msg['reaction']['message_id'], $msg['reaction']['emoji'] ?? null, $user);

                        continue;
                    }
                    if (($msg['type'] ?? '') === 'system') {
                        continue;
                    }
                    yield $this->message($msg, $contact, $user, false);
                }
                foreach ($v['statuses'] ?? [] as $s) {
                    $err = $s['errors'][0] ?? null;
                    yield new InboundStatus($s['status'] === 'played' ? 'read' : $s['status'], $s['id'],
                        $err ? ($err['error_data']['details'] ?? $err['message'] ?? $err['title'] ?? 'Gagal') : null,
                        meta: array_filter(['uuid' => $s['biz_opaque_callback_data'] ?? null, 'category' => $s['pricing']['category'] ?? null, 'pricing_type' => $s['pricing']['type'] ?? null]));
                }
            }
        }
    }

    private function message(array $m, array $contact, string $user, bool $echo): InboundMessage
    {
        $type = $m['type'] ?? 'text';
        $body = $m[$type] ?? [];
        $text = null;
        $att = [];
        $payload = [];
        switch ($type) {
            case 'text': $text = $body['body'] ?? '';
                break;
            case 'image': case 'video': case 'audio': case 'document': case 'sticker':
                $text = $body['caption'] ?? null;
                $att[] = array_filter(['type' => $type === 'document' ? 'file' : $type, 'media_id' => $body['id'] ?? null, 'url' => $body['url'] ?? null, 'mime' => $body['mime_type'] ?? null, 'name' => $body['filename'] ?? null, 'voice' => $body['voice'] ?? null]);
                $type = $type === 'document' ? 'file' : $type;
                break;
            case 'button': $text = $body['text'] ?? '';
                $payload = ['choice' => ['id' => $body['payload'] ?? '', 'title' => $text]];
                $type = 'text';
                break;
            case 'interactive':
                $r = $body['button_reply'] ?? $body['list_reply'] ?? null;
                if (isset($body['call_permission_reply'])) {
                    $text = \App\Voice\WhatsAppCalls::permission($this->channel, $user, $body['call_permission_reply']);
                } elseif ($r) {
                    $text = $r['title'] ?? '';
                    $payload = ['choice' => ['id' => $r['id'] ?? '', 'title' => $text]];
                } else {
                    $form = json_decode($body['nfm_reply']['response_json'] ?? '{}', true) ?: [];
                    unset($form['flow_token']);
                    $text = 'Formulir WhatsApp diisi: '.collect($form)->map(fn ($x, $k) => "{$k}: ".(is_scalar($x) ? $x : json_encode($x)))->implode(', ');
                    $payload = ['form' => $form];
                }
                $type = 'text';
                break;
            case 'location': $payload = ['location' => ['lat' => $body['latitude'] ?? null, 'lng' => $body['longitude'] ?? null, 'name' => $body['name'] ?? null, 'address' => $body['address'] ?? null]];
                $text = trim(($body['name'] ?? '').' '.($body['address'] ?? ''));
                break;
            case 'contacts': $type = 'contact';
                $list = $m['contacts'] ?? [];
                $text = collect($list)->map(fn ($x) => ($x['name']['formatted_name'] ?? '').' '.($x['phones'][0]['phone'] ?? ''))->implode("\n");
                break;
            case 'order': $payload = ['order' => $body];
                $text = 'Pesanan katalog: '.collect($body['product_items'] ?? [])->map(fn ($x) => $x['quantity'].'x '.$x['product_retailer_id'])->implode(', ');
                break;
            default: $text = 'Jenis pesan ini belum didukung WhatsApp Cloud API.';
                $type = 'text';
        }
        $phone = preg_match('/^\d{8,15}$/', $user) ? $user : null;
        $ref = $m['referral'] ?? null;

        return new InboundMessage(
            userId: $user, externalId: $m['id'] ?? null, type: $type, text: $text, attachments: $att, payload: $payload,
            name: $contact['profile']['name'] ?? null, username: $contact['profile']['username'] ?? null, phone: $phone,
            at: isset($m['timestamp']) ? Carbon::createFromTimestamp((int) $m['timestamp']) : null,
            replyTo: $m['context']['id'] ?? null,
            referral: $ref ? array_filter(['ad_id' => $ref['source_id'] ?? null, 'click_id' => $ref['ctwa_clid'] ?? null, 'headline' => $ref['headline'] ?? null, 'body' => $ref['body'] ?? null, 'url' => $ref['source_url'] ?? null, 'type' => $ref['source_type'] ?? 'ad']) : null,
            isEcho: $echo, meta: array_filter(['bsuid' => $m['from_user_id'] ?? $contact['user_id'] ?? null]),
        );
    }

    private function templateChange(string $field, array $v): void
    {
        $t = MessageTemplate::where('channel_id', $this->channel->id)->where(fn ($q) => $q->where('external_id', (string) ($v['message_template_id'] ?? ''))
            ->orWhere(fn ($x) => $x->where('name', $v['message_template_name'] ?? '')->where('language', $v['message_template_language'] ?? '')))->first();
        if (! $t) {
            return;
        }
        if ($field === 'message_template_status_update') {
            $t->update(['status' => strtoupper($v['event'] ?? $t->status), 'rejected_reason' => ($v['reason'] ?? 'NONE') === 'NONE' ? null : $v['reason']]);
        } elseif (! empty($v['new_category'])) {
            $t->update(['category' => $v['new_category']]);
        }
    }

    public function fetchTemplates(): array
    {
        $this->need('waba_id');
        $out = [];
        $after = null;
        do {
            $r = $this->api()->get($this->channel->cred('waba_id').'/message_templates', array_filter(['fields' => 'id,name,status,category,language,components,rejected_reason', 'limit' => 100, 'after' => $after]));
            if ($r->failed()) {
                $this->metaFail($r);
            }
            foreach ($r->json('data') ?? [] as $t) {
                $c = collect($t['components'] ?? [])->keyBy('type');
                $out[] = [
                    'external_id' => $t['id'], 'name' => $t['name'], 'status' => $t['status'], 'category' => $t['category'], 'language' => $t['language'],
                    'header_type' => $c['HEADER']['format'] ?? null, 'header' => $c['HEADER']['text'] ?? null, 'body' => $c['BODY']['text'] ?? '', 'footer' => $c['FOOTER']['text'] ?? null,
                    'buttons' => collect($c['BUTTONS']['buttons'] ?? [])->map(fn ($b) => array_filter(['type' => $b['type'], 'text' => $b['text'] ?? null, 'url' => $b['url'] ?? null, 'phone' => $b['phone_number'] ?? null]))->all() ?: null,
                    'examples' => $c['BODY']['example']['body_text'][0] ?? null, 'rejected_reason' => ($t['rejected_reason'] ?? 'NONE') === 'NONE' ? null : $t['rejected_reason'],
                ];
            }
            $after = $r->json('paging.next') ? $r->json('paging.cursors.after') : null;
        } while ($after);

        return $out;
    }

    public function submitTemplate(MessageTemplate $t): array
    {
        $this->need('waba_id');
        $r = $this->api()->post($this->channel->cred('waba_id').'/message_templates', self::templatePayload($t));
        if ($r->failed()) {
            throw new ChannelException('Meta: '.($r->json('error.error_user_msg') ?? $r->json('error.message') ?? 'ditolak'));
        }

        return ['external_id' => $r->json('id'), 'status' => $r->json('status', 'PENDING'), 'category' => $r->json('category', $t->category)];
    }

    public static function templatePayload(MessageTemplate $t): array
    {
        $components = [];
        if ($t->header_type === 'TEXT' && $t->header) {
            $components[] = ['type' => 'HEADER', 'format' => 'TEXT', 'text' => $t->header];
        }
        $body = ['type' => 'BODY', 'text' => $t->body];
        if ($n = $t->variableCount()) {
            $body['example'] = ['body_text' => [array_map(fn ($i) => (string) ($t->examples[$i] ?? 'contoh'), range(0, $n - 1))]];
        }
        $components[] = $body;
        if ($t->footer) {
            $components[] = ['type' => 'FOOTER', 'text' => $t->footer];
        }
        if ($t->buttons) {
            $components[] = ['type' => 'BUTTONS', 'buttons' => array_map(fn ($b) => match ($b['type']) {
                'URL' => ['type' => 'URL', 'text' => $b['text'], 'url' => $b['url'] ?? ''],
                'PHONE_NUMBER' => ['type' => 'PHONE_NUMBER', 'text' => $b['text'], 'phone_number' => $b['phone'] ?? ''],
                default => ['type' => 'QUICK_REPLY', 'text' => $b['text']],
            }, $t->buttons)];
        }

        return ['name' => $t->name, 'language' => $t->language, 'category' => $t->category, 'components' => $components];
    }
}
