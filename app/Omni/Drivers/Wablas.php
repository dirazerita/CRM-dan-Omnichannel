<?php

namespace App\Omni\Drivers;

use App\Models\Conversation;
use App\Models\Message;
use App\Omni\ChannelException;
use App\Omni\InboundMessage;
use App\Omni\InboundStatus;
use App\Support\Phone;
use App\Support\SafeHttp;
use Illuminate\Http\Request;

/** Gateway WhatsApp Wablas (tidak resmi). Bentuk webhook masuk belum bisa dicek di dokumen resminya. */
class Wablas extends Driver
{
    private function url(string $path): string
    {
        return rtrim((string) $this->channel->cred('base_url'), '/').$path;
    }

    private function auth(): array
    {
        return ['Authorization' => $this->channel->cred('token').'.'.$this->channel->cred('secret_key')];
    }

    public function test(): string
    {
        $this->need('base_url', 'token', 'secret_key');
        $r = SafeHttp::to($u = $this->url('/api/device/info'))->withHeaders($this->auth())->get($u, ['token' => $this->channel->cred('token')]);
        if (! $r->json('status')) {
            throw new ChannelException('Wablas: '.($r->json('message') ?? 'token tidak diterima'));
        }

        return 'Device terhubung, sisa kuota '.($r->json('data.quota') ?? '-');
    }

    public function verify(Request $request): bool
    {
        return true;
    }

    public function send(Message $m, Conversation $c): ?string
    {
        $this->need('base_url', 'token', 'secret_key');
        $phone = $c->contact->phone ?? $c->identity?->external_id;
        $a = $m->attachments[0] ?? null;
        $type = $a ? (in_array($a['type'] ?? '', ['image', 'video', 'audio'], true) ? $a['type'] : 'document') : 'message';
        $row = ['phone' => $phone, 'ref_id' => $m->uuid] + ($a ? [$type => $this->publicUrl($a), 'caption' => (string) $m->body] : ['message' => $this->textWithOptions($m)]);
        $r = SafeHttp::to($u = $this->url('/api/v2/send-'.$type))->withHeaders($this->auth())->post($u, ['data' => [$row]]);
        if (! $r->json('status')) {
            throw new ChannelException('Wablas: '.($r->json('message') ?? 'gagal'), $r->serverError());
        }

        return $r->json('data.messages.0.id');
    }

    public function parse(array $p): iterable
    {
        if (isset($p['status'], $p['id']) && ! isset($p['message'])) {
            $s = ['sent' => 'sent', 'delivered' => 'delivered', 'read' => 'read', 'reject' => 'failed', 'cancel' => 'failed'][strtolower($p['status'])] ?? null;
            if ($s) {
                yield new InboundStatus($s, (string) $p['id'], $p['note'] ?? null);
            }

            return;
        }
        $phone = (string) ($p['phone'] ?? $p['sender'] ?? '');
        if ($phone === '' || ! empty($p['isGroup'])) {
            return;
        }
        $t = strtolower((string) ($p['messageType'] ?? 'text'));
        $type = in_array($t, ['image', 'video', 'audio'], true) ? $t : (empty($p['url']) ? 'text' : 'file');
        yield new InboundMessage(userId: $phone, externalId: isset($p['id']) ? (string) $p['id'] : null, type: $type, text: (string) ($p['message'] ?? ''),
            attachments: $type === 'text' ? [] : [array_filter(['type' => $type, 'url' => $p['url'] ?? null, 'name' => $p['file'] ?? null, 'mime' => $p['mimeType'] ?? null])], name: $p['pushName'] ?? null, phone: Phone::normalize($phone));
    }
}
