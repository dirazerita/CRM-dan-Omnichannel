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

/** Kanal kustom: JSON dua arah bertanda tangan HMAC SHA-256 (header X-Signature). */
class Custom extends Driver
{
    private function post(array $data): \Illuminate\Http\Client\Response
    {
        $this->need('outbound_url', 'secret');
        $json = json_encode($data);

        return SafeHttp::to($u = $this->channel->cred('outbound_url'))->withHeaders(['X-Signature' => hash_hmac('sha256', $json, $this->channel->cred('secret'))])->withBody($json, 'application/json')->post($u);
    }

    public function test(): string
    {
        $r = $this->post(['event' => 'ping']);
        if ($r->failed()) {
            throw new ChannelException('Endpoint menjawab kode '.$r->status());
        }

        return 'Endpoint menjawab dengan baik';
    }

    public function verify(Request $request): bool
    {
        $s = $this->channel->cred('secret');

        return $s && hash_equals(hash_hmac('sha256', $request->getContent(), $s), (string) $request->header('X-Signature'));
    }

    public function send(Message $m, Conversation $c): ?string
    {
        $r = $this->post(['event' => 'message', 'id' => $m->uuid, 'user_id' => $c->identity?->external_id, 'type' => $m->type, 'text' => $m->body, 'payload' => $m->payload,
            'attachments' => array_map(fn ($a) => ['type' => $a['type'] ?? 'file', 'url' => $this->publicUrl($a), 'name' => $a['name'] ?? null], $m->attachments ?? [])]);
        if ($r->failed()) {
            $this->fail($r, 'Kanal kustom');
        }

        return (string) ($r->json('id') ?? $m->uuid);
    }

    public function parse(array $p): iterable
    {
        if (isset($p['status'], $p['id']) && ! isset($p['user_id'])) {
            if (in_array($p['status'], ['sent', 'delivered', 'read', 'failed'], true)) {
                yield new InboundStatus($p['status'], (string) $p['id'], $p['error'] ?? null);
            }

            return;
        }
        if (empty($p['user_id'])) {
            return;
        }
        yield new InboundMessage(userId: (string) $p['user_id'], externalId: isset($p['id']) ? (string) $p['id'] : null, type: $p['type'] ?? 'text', text: $p['text'] ?? null, attachments: $p['attachments'] ?? [],
            payload: isset($p['choice']) ? ['choice' => ['id' => $p['choice'], 'title' => $p['text'] ?? $p['choice']]] : [], name: $p['name'] ?? null, phone: Phone::normalize($p['phone'] ?? null), email: $p['email'] ?? null);
    }
}
