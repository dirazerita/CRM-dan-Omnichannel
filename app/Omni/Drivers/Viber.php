<?php

namespace App\Omni\Drivers;

use App\Models\Conversation;
use App\Models\Message;
use App\Omni\ChannelException;
use App\Omni\InboundMessage;
use App\Omni\InboundStatus;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;

/** Viber REST Bot API. Dok: developers.viber.com/docs/api/rest-bot-api */
class Viber extends Driver
{
    private function call(string $path, array $data): array
    {
        $this->need('token');
        $r = Http::timeout(25)->withHeaders(['X-Viber-Auth-Token' => $this->channel->cred('token')])->post('https://chatapi.viber.com/pa/'.$path, $data);
        if ((int) $r->json('status', -1) !== 0) {
            throw new ChannelException('Viber: '.($r->json('status_message') ?? 'gagal'), $r->serverError());
        }

        return $r->json();
    }

    public function test(): string
    {
        $info = $this->call('get_account_info', (array) new \stdClass);
        $this->call('set_webhook', ['url' => $this->channel->webhookUrl(), 'event_types' => ['delivered', 'seen', 'failed', 'conversation_started']]);

        return 'Terhubung ke '.($info['name'] ?? 'bot Viber');
    }

    public function verify(Request $request): bool
    {
        $t = $this->channel->cred('token');

        return $t && hash_equals(hash_hmac('sha256', $request->getContent(), $t), (string) $request->header('X-Viber-Content-Signature'));
    }

    public function send(Message $m, Conversation $c): ?string
    {
        return (string) $this->call('send_message', $this->body($m, $c))['message_token'];
    }

    public function body(Message $m, Conversation $c): array
    {
        $b = ['receiver' => $c->identity?->external_id, 'sender' => ['name' => mb_substr($this->channel->cred('sender_name', $this->channel->name), 0, 28)], 'tracking_data' => $m->uuid];
        if ($a = $m->attachments[0] ?? null) {
            $url = $this->publicUrl($a);

            return $b + match ($a['type'] ?? '') {
                'image' => ['type' => 'picture', 'text' => mb_substr((string) $m->body, 0, 120), 'media' => $url],
                'video' => ['type' => 'video', 'media' => $url, 'size' => $a['size'] ?? 0],
                default => ['type' => 'file', 'media' => $url, 'size' => $a['size'] ?? 0, 'file_name' => $a['name'] ?? 'berkas'],
            };
        }
        $options = $this->options($m);
        $url = $m->payload['url_button'] ?? null;

        return $b + ['type' => 'text', 'text' => $m->body.($url ? "\n\n{$url['title']}: {$url['url']}" : '')]
            + ($options ? ['keyboard' => ['Type' => 'keyboard', 'Buttons' => array_map(fn ($o) => ['ActionType' => 'reply', 'ActionBody' => $o[0], 'Text' => $o[1]], $options)]] : []);
    }

    public function parse(array $p): iterable
    {
        $e = $p['event'] ?? '';
        if ($e === 'message') {
            $m = $p['message'];
            $t = ['picture' => 'image', 'video' => 'video', 'file' => 'file'][$m['type']] ?? 'text';
            yield new InboundMessage(userId: $p['sender']['id'], externalId: (string) $p['message_token'], type: $t, text: $m['text'] ?? null,
                attachments: $t === 'text' ? [] : [array_filter(['type' => $t, 'url' => $m['media'] ?? null, 'name' => $m['file_name'] ?? null])],
                payload: ['choice' => ['id' => $m['text'] ?? '', 'title' => $m['text'] ?? '']], name: $p['sender']['name'] ?? null, avatar: $p['sender']['avatar'] ?? null, at: Carbon::createFromTimestampMs((int) $p['timestamp']));
        } elseif (in_array($e, ['delivered', 'seen', 'failed'], true)) {
            yield new InboundStatus($e === 'seen' ? 'read' : $e, (string) $p['message_token'], $e === 'failed' ? ($p['desc'] ?? 'Gagal') : null);
        }
    }
}
