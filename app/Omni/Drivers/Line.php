<?php

namespace App\Omni\Drivers;

use App\Models\Conversation;
use App\Models\Message;
use App\Omni\ChannelException;
use App\Omni\InboundMessage;
use Carbon\Carbon;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;

/** LINE Messaging API. Dok: developers.line.biz/en/reference/messaging-api */
class Line extends Driver
{
    private function api(string $host = 'https://api.line.me'): PendingRequest
    {
        $this->need('access_token');

        return Http::baseUrl($host.'/v2/bot')->withToken($this->channel->cred('access_token'))->timeout(25);
    }

    public function test(): string
    {
        $r = $this->api()->get('/info');
        if ($r->failed()) {
            $this->fail($r, 'LINE');
        }
        $this->api()->put('/channel/webhook/endpoint', ['endpoint' => $this->channel->webhookUrl()]);

        return 'Terhubung ke '.$r->json('displayName').' ('.$r->json('basicId').')';
    }

    public function verify(Request $request): bool
    {
        $s = $this->channel->cred('channel_secret');

        return $s && hash_equals(base64_encode(hash_hmac('sha256', $request->getContent(), $s, true)), (string) $request->header('x-line-signature'));
    }

    public function send(Message $m, Conversation $c): ?string
    {
        $messages = [$this->body($m)];
        $last = $c->messages()->where('direction', 'in')->latest('id')->first();
        $token = $last?->payload['reply_token'] ?? null;
        // Token balasan gratis, sekali pakai, dan hanya berlaku sekitar satu menit.
        if ($token && $last->created_at->gt(now()->subSeconds(50)) && empty($last->payload['reply_token_used'])) {
            $last->update(['payload' => array_merge($last->payload, ['reply_token_used' => true])]);
            $r = $this->api()->post('/message/reply', ['replyToken' => $token, 'messages' => $messages]);
            if ($r->ok()) {
                return $r->json('sentMessages.0.id');
            }
        }
        $r = $this->api()->withHeaders(['X-Line-Retry-Key' => $m->uuid])->post('/message/push', ['to' => $c->identity?->external_id, 'messages' => $messages]);
        if ($r->failed() && $r->status() !== 409) {
            $this->fail($r, 'LINE', $r->status() === 429 ? 'kuota pesan LINE bulan ini habis' : null);
        }

        return $r->json('sentMessages.0.id');
    }

    public function body(Message $m): array
    {
        $p = $m->payload ?? [];
        if ($a = $m->attachments[0] ?? null) {
            $url = $this->publicUrl($a);

            return match ($a['type'] ?? '') {
                'image' => ['type' => 'image', 'originalContentUrl' => $url, 'previewImageUrl' => $url],
                'audio' => ['type' => 'audio', 'originalContentUrl' => $url, 'duration' => (int) ($a['duration'] ?? 10000)],
                // LINE tidak punya pesan dokumen, jadi berkas dikirim sebagai tautan.
                default => ['type' => 'text', 'text' => trim($m->body."\n".($a['name'] ?? 'Berkas').': '.$url)],
            };
        }
        if ($loc = $p['location'] ?? null) {
            return ['type' => 'location', 'title' => $loc['name'] ?? 'Lokasi', 'address' => $loc['address'] ?? '-', 'latitude' => $loc['lat'], 'longitude' => $loc['lng']];
        }
        $options = array_slice($this->options($m), 0, 13);
        $text = $m->body.(($u = $p['url_button'] ?? null) ? "\n\n{$u['title']}: {$u['url']}" : '');

        return ['type' => 'text', 'text' => mb_substr($text, 0, 5000)] + ($options ? ['quickReply' => ['items' => array_map(fn ($o) => ['type' => 'action', 'action' => ['type' => 'postback', 'label' => mb_substr($o[1], 0, 20), 'data' => mb_substr($o[0], 0, 300), 'displayText' => $o[1]]], $options)]] : []);
    }

    public function download(array $a): ?array
    {
        if (empty($a['media_id'])) {
            return parent::download($a);
        }
        $r = $this->api('https://api-data.line.me')->get('/message/'.$a['media_id'].'/content');

        return $r->ok() ? [$r->body(), $r->header('Content-Type')] : null;
    }

    public function profile(string $userId): array
    {
        $r = $this->api()->get('/profile/'.$userId);

        return $r->ok() ? array_filter(['name' => $r->json('displayName'), 'avatar' => $r->json('pictureUrl')]) : [];
    }

    public function parse(array $payload): iterable
    {
        foreach ($payload['events'] ?? [] as $e) {
            $user = $e['source']['userId'] ?? null;
            if (! $user || ($e['source']['type'] ?? '') !== 'user' || ($e['mode'] ?? 'active') !== 'active') {
                continue;
            }
            $at = Carbon::createFromTimestampMs((int) $e['timestamp']);
            $rt = ['reply_token' => $e['replyToken'] ?? null];
            if ($e['type'] === 'postback') {
                yield new InboundMessage(userId: $user, externalId: $e['webhookEventId'] ?? null, text: $e['postback']['data'], payload: $rt + ['choice' => ['id' => $e['postback']['data'], 'title' => $e['postback']['data']]], at: $at);
            } elseif ($e['type'] === 'message') {
                $m = $e['message'];
                $t = $m['type'];
                $media = in_array($t, ['image', 'video', 'audio', 'file'], true);
                yield new InboundMessage(userId: $user, externalId: $m['id'], type: $t === 'sticker' ? 'sticker' : $t, text: $m['text'] ?? ($t === 'sticker' ? 'Stiker '.implode(' ', $m['keywords'] ?? []) : ($m['address'] ?? null)),
                    attachments: $media ? [array_filter(['type' => $t, 'media_id' => $m['id'], 'name' => $m['fileName'] ?? null])] : [],
                    payload: $rt + ($t === 'location' ? ['location' => ['lat' => $m['latitude'], 'lng' => $m['longitude'], 'address' => $m['address'] ?? null]] : []), at: $at, replyTo: $m['quotedMessageId'] ?? null);
            }
        }
    }

    public function submitTemplate(\App\Models\MessageTemplate $template): array
    {
        throw new ChannelException('LINE tidak memakai template.');
    }
}
