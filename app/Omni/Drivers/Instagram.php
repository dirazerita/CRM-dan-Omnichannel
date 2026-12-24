<?php

namespace App\Omni\Drivers;

use App\Models\Conversation;
use App\Models\Message;
use App\Omni\InboundMessage;
use Illuminate\Support\Facades\Http;

/** Instagram API dengan Instagram Login. Dok: developers.facebook.com/documentation/instagram-platform */
class Instagram extends Messenger
{
    protected string $host = 'https://graph.instagram.com';

    protected function accountId(): string
    {
        return (string) $this->channel->cred('ig_id');
    }

    public function test(): string
    {
        $this->need('ig_id', 'access_token', 'app_secret');
        $r = $this->api()->get('me', ['fields' => 'user_id,username']);
        if ($r->failed()) {
            $this->metaFail($r);
        }
        $s = $this->api()->post('me/subscribed_apps?subscribed_fields=messages,messaging_postbacks,message_reactions,messaging_seen,messaging_referral,comments');
        if ($s->failed()) {
            $this->metaFail($s);
        }

        return 'Terhubung ke @'.$r->json('username');
    }

    /** Batas Instagram adalah 1.000 bita, bukan huruf. */
    public function body(Message $m, Conversation $c): array
    {
        $b = parent::body($m, $c);
        if (isset($b['message']['text'])) {
            $b['message']['text'] = mb_strcut($b['message']['text'], 0, 1000);
        }
        unset($b['message']['metadata']);

        return $b;
    }

    protected function replyComment(Message $m, Conversation $c): ?string
    {
        $r = $this->api()->post($this->lastCommentId($c).'/replies', ['message' => $m->body]);
        if ($r->failed()) {
            $this->metaFail($r);
        }

        return $r->json('id');
    }

    public function hideComment(Conversation $c, bool $hide): void
    {
        $r = $this->api()->post($this->lastCommentId($c), ['hide' => $hide]);
        if ($r->failed()) {
            $this->metaFail($r);
        }
    }

    public function profile(string $userId): array
    {
        $r = $this->api()->get($userId, ['fields' => 'name,username,profile_pic,follower_count']);

        return $r->ok() ? array_filter(['name' => $r->json('name') ?: $r->json('username'), 'username' => $r->json('username'), 'avatar' => $r->json('profile_pic'), 'followers' => $r->json('follower_count')]) : [];
    }

    protected function comment(string $field, array $v): ?InboundMessage
    {
        if (! in_array($field, ['comments', 'live_comments'], true)) {
            return null;
        }
        $from = (string) ($v['from']['id'] ?? '');
        $id = (string) ($v['id'] ?? $v['comment_id'] ?? '');
        if ($id === '' || $from === '' || $from === $this->accountId()) {
            return null;
        }
        $media = $v['media'] ?? [];

        return new InboundMessage(
            userId: $from, externalId: $id, text: $v['text'] ?? '', name: $v['from']['username'] ?? null, username: $v['from']['username'] ?? null,
            referral: ! empty($media['ad_id']) ? ['ad_id' => $media['ad_id'], 'headline' => $media['ad_title'] ?? null, 'type' => 'ad'] : null,
            kind: 'comment', threadId: ($media['id'] ?? '').':'.$from, subject: 'Komentar di postingan Instagram', meta: ['post_id' => $media['id'] ?? null],
        );
    }

    /** Token 60 hari diperpanjang sebelum habis. */
    public function refreshToken(): void
    {
        $r = Http::timeout(20)->get('https://graph.instagram.com/refresh_access_token', ['grant_type' => 'ig_refresh_token', 'access_token' => $this->channel->cred('access_token')]);
        if ($r->ok() && $r->json('access_token')) {
            $this->channel->update(['credentials' => array_merge($this->channel->credentials, ['access_token' => $r->json('access_token')])]);
            $this->channel->putState(['token_refreshed_at' => now()->toIso8601String()]);
        }
    }
}
