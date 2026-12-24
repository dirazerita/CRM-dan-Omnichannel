<?php

namespace App\Omni\Drivers;

use App\Models\Conversation;
use App\Models\Message;
use App\Omni\ChannelException;
use App\Omni\InboundMessage;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Symfony\Component\HttpFoundation\Response;

/** DM X (Twitter). X menagih tiap DM masuk dan keluar. DM terenkripsi (X Chat) tidak bisa dibaca di sini. */
class XDm extends Driver
{
    use UsesOAuth;

    private const API = 'https://api.x.com/2';

    protected function oauth(): array
    {
        return ['auth' => 'https://x.com/i/oauth2/authorize', 'token' => self::API.'/oauth2/token', 'scopes' => 'dm.read dm.write tweet.read users.read offline.access', 'basic' => true];
    }

    public function test(): string
    {
        $me = $this->http()->get(self::API.'/users/me');
        if ($me->failed()) {
            $this->fail($me, 'X', $me->json('detail') ?? $me->json('title'));
        }
        $this->channel->putState(['user_id' => $me->json('data.id'), 'username' => $me->json('data.username')]);
        $this->subscribe((string) $me->json('data.id'));

        return 'Terhubung ke @'.$me->json('data.username');
    }

    /** Daftarkan webhook dan langganan DM masuk. Butuh bearer token aplikasi. */
    private function subscribe(string $userId): void
    {
        $this->need('bearer');
        $app = Http::withToken($this->channel->cred('bearer'))->acceptJson()->timeout(25);
        $url = $this->channel->webhookUrl();
        $list = $app->get(self::API.'/webhooks')->json('data') ?? [];
        $hook = collect($list)->firstWhere('url', $url)['id'] ?? null;
        if (! $hook) {
            $r = $app->post(self::API.'/webhooks', ['url' => $url]);
            $hook = $r->json('data.id') ?? throw new ChannelException('X belum menerima alamat webhook: '.($r->json('detail') ?? $r->json('errors.0.message') ?? 'kode '.$r->status()));
        }
        $r = $this->http()->post(self::API.'/activity/subscriptions', ['event_type' => 'dm.received', 'filter' => ['user_id' => $userId], 'webhook_id' => $hook, 'tag' => 'crm']);
        if ($r->failed() && $r->status() !== 409 && ! str_contains(strtolower($r->body()), 'duplicate')) {
            throw new ChannelException('X belum mengizinkan langganan DM: '.($r->json('detail') ?? $r->json('errors.0.message') ?? 'kode '.$r->status()));
        }
    }

    public function challenge(Request $request): ?Response
    {
        $t = (string) $request->query('crc_token');

        return $t !== '' && $this->channel->cred('client_secret') ? response()->json(['response_token' => 'sha256='.base64_encode(hash_hmac('sha256', $t, $this->channel->cred('client_secret'), true))]) : null;
    }

    public function verify(Request $request): bool
    {
        $s = $this->channel->cred('client_secret');

        return $s && hash_equals('sha256='.base64_encode(hash_hmac('sha256', $request->getContent(), $s, true)), (string) $request->header('X-Twitter-Webhooks-Signature-OAuth2'));
    }

    public function send(Message $m, Conversation $c): ?string
    {
        if ($m->attachments) {
            throw new ChannelException('Lampiran belum didukung di X. Kirim teks atau tautan.');
        }
        $r = $this->http()->post(self::API.'/dm_conversations/with/'.rawurlencode((string) $c->identity?->external_id).'/messages', ['text' => $this->textWithOptions($m)]);
        if ($r->failed()) {
            $this->fail($r, 'X', $r->json('detail') ?? $r->json('title'));
        }

        return $r->json('data.dm_event_id');
    }

    public function parse(array $p): iterable
    {
        $d = $p['data'] ?? [];
        if (($d['event_type'] ?? '') !== 'dm.received') {
            return;
        }
        foreach ($d['payload']['direct_message_events'] ?? [] as $e) {
            $x = $e['message_create'] ?? [];
            $from = (string) ($x['sender_id'] ?? '');
            if ($from === '' || $from === (string) ($this->channel->state['user_id'] ?? '')) {
                continue;
            }
            $u = $d['payload']['users'][$from]['data'] ?? $d['payload']['users'][$from] ?? [];
            yield new InboundMessage(userId: $from, externalId: (string) $e['id'], text: $x['message_data']['text'] ?? null, name: $u['name'] ?? null, username: $u['username'] ?? null,
                at: isset($e['created_timestamp']) ? Carbon::createFromTimestampMs((int) $e['created_timestamp']) : null);
        }
    }
}
