<?php

namespace App\Omni\Drivers;

use App\Models\Conversation;
use App\Models\Message;
use App\Omni\InboundMessage;
use App\Omni\InboundReaction;
use Carbon\Carbon;
use Illuminate\Http\Client\Response as HttpResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;

/** Telegram Bot API. Dok: core.telegram.org/bots/api */
class Telegram extends Driver
{
    private function call(string $method, array $data = []): HttpResponse
    {
        $this->need('token');

        return Http::timeout(25)->post('https://api.telegram.org/bot'.$this->channel->cred('token').'/'.$method, $data);
    }

    public function test(): string
    {
        $me = $this->call('getMe');
        if (! $me->json('ok')) {
            $this->fail($me, 'Telegram');
        }
        $hook = $this->call('setWebhook', ['url' => $this->channel->webhookUrl(), 'secret_token' => $this->channel->setting('verify_token'), 'allowed_updates' => ['message', 'edited_message', 'callback_query', 'message_reaction', 'my_chat_member']]);
        if (! $hook->json('ok')) {
            $this->fail($hook, 'Telegram');
        }
        $this->channel->putState(['username' => $me->json('result.username')]);

        return 'Terhubung ke @'.$me->json('result.username').' dan webhook sudah dipasang';
    }

    public function verify(Request $request): bool
    {
        $s = (string) $this->channel->setting('verify_token');

        return $s !== '' && hash_equals($s, (string) $request->header('X-Telegram-Bot-Api-Secret-Token'));
    }

    public function send(Message $m, Conversation $c): ?string
    {
        [$method, $data] = $this->body($m, $c);
        $r = $this->call($method, $data);
        if (! $r->json('ok')) {
            $this->fail($r, 'Telegram', $r->status() === 403 ? 'pelanggan memblokir bot atau belum menekan Start' : null);
        }

        return $r->json('result.chat.id').':'.$r->json('result.message_id');
    }

    public function body(Message $m, Conversation $c): array
    {
        $chat = $c->identity?->external_id;
        $data = ['chat_id' => $chat];
        if ($m->replyTo?->external_id) {
            $data['reply_parameters'] = ['message_id' => (int) explode(':', $m->replyTo->external_id)[1], 'allow_sending_without_reply' => true];
        }
        $p = $m->payload ?? [];
        if ($loc = $p['location'] ?? null) {
            return ['sendLocation', $data + ['latitude' => $loc['lat'], 'longitude' => $loc['lng']]];
        }
        if ($a = $m->attachments[0] ?? null) {
            [$method, $key] = ['image' => ['sendPhoto', 'photo'], 'video' => ['sendVideo', 'video'], 'audio' => ['sendVoice', 'voice']][$a['type'] ?? ''] ?? ['sendDocument', 'document'];

            return [$method, $data + [$key => $this->publicUrl($a), 'caption' => mb_substr((string) $m->body, 0, 1024)]];
        }
        $rows = array_map(fn ($o) => [['text' => $o[1], 'callback_data' => mb_strcut($o[0], 0, 64)]], $this->options($m));
        if ($u = $p['url_button'] ?? null) {
            $rows[] = [['text' => $u['title'], 'url' => $u['url']]];
        }

        return ['sendMessage', $data + ['text' => mb_substr((string) $m->body, 0, 4096)] + ($rows ? ['reply_markup' => ['inline_keyboard' => $rows]] : [])];
    }

    public function react(Message $m, Conversation $c, ?string $emoji): void
    {
        [$chat, $id] = explode(':', (string) $m->external_id) + [null, null];
        $this->call('setMessageReaction', ['chat_id' => $chat, 'message_id' => (int) $id, 'reaction' => $emoji ? [['type' => 'emoji', 'emoji' => $emoji]] : []]);
    }

    public function download(array $a): ?array
    {
        if (empty($a['media_id'])) {
            return null;
        }
        $path = $this->call('getFile', ['file_id' => $a['media_id']])->json('result.file_path');
        if (! $path) {
            return null;
        }
        $r = Http::timeout(60)->get('https://api.telegram.org/file/bot'.$this->channel->cred('token').'/'.$path);

        return $r->successful() ? [$r->body(), null] : null;
    }

    public function parse(array $u): iterable
    {
        if ($cb = $u['callback_query'] ?? null) {
            $this->channel->is_demo ?: $this->call('answerCallbackQuery', ['callback_query_id' => $cb['id']]);
            $title = collect($cb['message']['reply_markup']['inline_keyboard'] ?? [])->flatten(1)->firstWhere('callback_data', $cb['data'] ?? '')['text'] ?? ($cb['data'] ?? '');
            yield new InboundMessage(userId: (string) $cb['message']['chat']['id'], externalId: 'cb:'.$cb['id'], text: $title, payload: ['choice' => ['id' => $cb['data'] ?? '', 'title' => $title]], name: $this->name($cb['from']), username: $cb['from']['username'] ?? null, at: now());

            return;
        }
        if ($r = $u['message_reaction'] ?? null) {
            yield new InboundReaction($r['chat']['id'].':'.$r['message_id'], $r['new_reaction'][0]['emoji'] ?? null, (string) $r['chat']['id']);

            return;
        }
        $m = $u['message'] ?? null;
        if (! $m || ($m['chat']['type'] ?? '') !== 'private') {
            return;
        }
        $text = $m['text'] ?? $m['caption'] ?? null;
        $att = [];
        $type = 'text';
        $payload = [];
        $referral = null;
        if ($text && str_starts_with($text, '/start')) {
            $ref = trim(substr($text, 6));
            $referral = $ref !== '' ? ['ref' => $ref, 'type' => 'link'] : null;
            $text = '/start';
        }
        foreach (['photo' => 'image', 'video' => 'video', 'voice' => 'audio', 'audio' => 'audio', 'document' => 'file', 'sticker' => 'sticker'] as $k => $t) {
            if (! empty($m[$k])) {
                $f = $k === 'photo' ? end($m[$k]) : $m[$k];
                $type = $t;
                $att[] = array_filter(['type' => $t, 'media_id' => $f['file_id'], 'mime' => $f['mime_type'] ?? ($k === 'photo' ? 'image/jpeg' : ($k === 'sticker' ? 'image/webp' : null)), 'name' => $f['file_name'] ?? null]);
                break;
            }
        }
        if ($l = $m['location'] ?? null) {
            $type = 'location';
            $payload = ['location' => ['lat' => $l['latitude'], 'lng' => $l['longitude']]];
        }
        $phone = $m['contact']['phone_number'] ?? null;
        if ($phone) {
            $type = 'contact';
            $text = trim(($m['contact']['first_name'] ?? '').' '.$phone);
        }
        yield new InboundMessage(userId: (string) $m['chat']['id'], externalId: $m['chat']['id'].':'.$m['message_id'], type: $type, text: $text, attachments: $att, payload: $payload,
            name: $this->name($m['from']), username: $m['from']['username'] ?? null, phone: ($m['contact']['user_id'] ?? null) === $m['from']['id'] ? $phone : null,
            at: Carbon::createFromTimestamp($m['date']), replyTo: isset($m['reply_to_message']) ? $m['chat']['id'].':'.$m['reply_to_message']['message_id'] : null, referral: $referral);
    }

    private function name(array $f): string
    {
        return trim(($f['first_name'] ?? '').' '.($f['last_name'] ?? '')) ?: ($f['username'] ?? 'Telegram');
    }
}
