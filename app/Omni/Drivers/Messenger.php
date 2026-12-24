<?php

namespace App\Omni\Drivers;

use App\Models\Conversation;
use App\Models\Message;
use App\Omni\InboundMessage;
use App\Omni\InboundReaction;
use App\Omni\InboundStatus;
use Carbon\Carbon;

/** Messenger Platform + komentar halaman. Dok: developers.facebook.com/documentation/business-messaging/messenger-platform */
class Messenger extends MetaDriver
{
    protected function accountId(): string
    {
        return (string) $this->channel->cred('page_id');
    }

    public function test(): string
    {
        $this->need('page_id', 'access_token', 'app_secret');
        $r = $this->api()->get($this->accountId(), ['fields' => 'name']);
        if ($r->failed()) {
            $this->metaFail($r);
        }
        $s = $this->api()->post($this->accountId().'/subscribed_apps', ['subscribed_fields' => 'messages,messaging_postbacks,message_deliveries,message_reads,message_echoes,message_reactions,messaging_referrals,feed']);
        if ($s->failed()) {
            $this->metaFail($s);
        }

        return 'Terhubung ke halaman '.$r->json('name');
    }

    public function send(Message $m, Conversation $c): ?string
    {
        $p = $m->payload ?? [];
        if ($c->kind === 'comment' && empty($p['private_reply'])) {
            return $this->replyComment($m, $c);
        }
        $r = $this->api()->post($this->accountId().'/messages', $this->body($m, $c));
        if ($r->failed()) {
            $this->metaFail($r);
        }

        return $r->json('message_id');
    }

    protected function replyComment(Message $m, Conversation $c): ?string
    {
        $r = $this->api()->post($this->lastCommentId($c).'/comments', ['message' => $m->body]);
        if ($r->failed()) {
            $this->metaFail($r);
        }

        return $r->json('id');
    }

    protected function lastCommentId(Conversation $c): string
    {
        return (string) ($c->messages()->where('direction', 'in')->latest('id')->value('external_id') ?? $c->external_id);
    }

    public function body(Message $m, Conversation $c): array
    {
        $p = $m->payload ?? [];
        $to = ! empty($p['private_reply']) ? ['comment_id' => $this->lastCommentId($c)] : ['id' => $c->identity?->external_id];
        $body = ['recipient' => $to, 'messaging_type' => 'RESPONSE'];
        if (! $c->windowOpen() && $m->sender_type === 'user') {
            // Tag agen manusia: boleh membalas sampai 7 hari bila izinnya sudah disetujui Meta.
            $body = ['recipient' => $to, 'messaging_type' => 'MESSAGE_TAG', 'tag' => 'HUMAN_AGENT'];
        }
        if ($m->replyTo?->external_id) {
            $body['reply_to'] = ['mid' => $m->replyTo->external_id];
        }
        if ($a = $m->attachments[0] ?? null) {
            $type = in_array($a['type'] ?? '', ['image', 'video', 'audio'], true) ? $a['type'] : 'file';

            return $body + ['message' => ['attachment' => ['type' => $type, 'payload' => ['url' => $this->publicUrl($a), 'is_reusable' => false]]]];
        }
        $options = $this->options($m);
        if ($options) {
            return $body + ['message' => ['text' => $m->body, 'quick_replies' => array_map(fn ($o) => ['content_type' => 'text', 'title' => mb_substr($o[1], 0, 20), 'payload' => $o[0]], array_slice($options, 0, 13))]];
        }
        if ($u = $p['url_button'] ?? null) {
            return $body + ['message' => ['attachment' => ['type' => 'template', 'payload' => ['template_type' => 'button', 'text' => mb_substr($m->body, 0, 640), 'buttons' => [['type' => 'web_url', 'title' => mb_substr($u['title'], 0, 20), 'url' => $u['url']]]]]]];
        }

        return $body + ['message' => ['text' => mb_substr((string) $m->body, 0, $this->maxText()), 'metadata' => $m->uuid]];
    }

    protected function maxText(): int
    {
        return 1990;
    }

    public function react(Message $m, Conversation $c, ?string $emoji): void
    {
        $r = $this->api()->post($this->accountId().'/messages', ['recipient' => ['id' => $c->identity?->external_id], 'sender_action' => $emoji ? 'react' : 'unreact', 'payload' => array_filter(['message_id' => $m->external_id, 'reaction' => $emoji])]);
        if ($r->failed()) {
            $this->metaFail($r);
        }
    }

    public function markRead(Message $m, Conversation $c): void
    {
        if ($c->kind === 'dm') {
            $this->api()->post($this->accountId().'/messages', ['recipient' => ['id' => $c->identity?->external_id], 'sender_action' => 'mark_seen']);
        }
    }

    public function hideComment(Conversation $c, bool $hide): void
    {
        $r = $this->api()->post($this->lastCommentId($c), ['is_hidden' => $hide]);
        if ($r->failed()) {
            $this->metaFail($r);
        }
    }

    public function profile(string $userId): array
    {
        $r = $this->api()->get($userId, ['fields' => 'first_name,last_name,profile_pic']);

        return $r->ok() ? array_filter(['name' => trim($r->json('first_name').' '.$r->json('last_name')), 'avatar' => $r->json('profile_pic')]) : [];
    }

    public function parse(array $payload): iterable
    {
        foreach ($payload['entry'] ?? [] as $entry) {
            foreach ($entry['messaging'] ?? [] as $e) {
                yield from $this->event($e);
            }
            foreach ($entry['changes'] ?? [] as $ch) {
                if ($i = $this->comment($ch['field'] ?? '', $ch['value'] ?? [])) {
                    yield $i;
                }
            }
        }
    }

    protected function event(array $e): iterable
    {
        $sender = (string) ($e['sender']['id'] ?? '');
        $at = isset($e['timestamp']) ? Carbon::createFromTimestampMs((int) $e['timestamp']) : null;
        $ref = $e['referral'] ?? $e['message']['referral'] ?? $e['postback']['referral'] ?? null;
        $referral = $ref ? array_filter(['ad_id' => $ref['ad_id'] ?? null, 'ref' => $ref['ref'] ?? null, 'type' => $ref['source'] ?? null]) : null;

        if ($msg = $e['message'] ?? null) {
            if (! empty($msg['is_deleted'])) {
                return;
            }
            $echo = ! empty($msg['is_echo']);
            $att = [];
            foreach ($msg['attachments'] ?? [] as $a) {
                $t = $a['type'] ?? 'file';
                $att[] = array_filter(['type' => match (true) {
                    in_array($t, ['image', 'video', 'audio', 'file', 'sticker'], true) => $t,
                    in_array($t, ['ig_reel', 'reel', 'story_mention', 'ig_post'], true) => 'link',
                    default => 'link',
                }, 'url' => $a['payload']['url'] ?? null, 'name' => $a['payload']['title'] ?? null]);
            }
            $qr = $msg['quick_reply']['payload'] ?? null;
            $story = $msg['reply_to']['story'] ?? null;
            yield new InboundMessage(
                userId: $echo ? (string) ($e['recipient']['id'] ?? '') : $sender, externalId: $msg['mid'] ?? null,
                type: $att ? ($att[0]['type'] === 'link' ? 'text' : $att[0]['type']) : 'text',
                text: ($msg['text'] ?? null) ?: ($story ? 'Membalas story Anda' : null), attachments: $att,
                payload: array_filter(['choice' => $qr !== null ? ['id' => $qr, 'title' => $msg['text'] ?? ''] : null, 'story' => $story]),
                at: $at, replyTo: $msg['reply_to']['mid'] ?? null, referral: $referral, isEcho: $echo, echoOf: $msg['metadata'] ?? null,
            );
        } elseif ($pb = $e['postback'] ?? null) {
            yield new InboundMessage(userId: $sender, externalId: $pb['mid'] ?? null, text: $pb['title'] ?? '', payload: ['choice' => ['id' => $pb['payload'] ?? '', 'title' => $pb['title'] ?? '']], at: $at, referral: $referral);
        } elseif ($r = $e['reaction'] ?? null) {
            yield new InboundReaction((string) $r['mid'], ($r['action'] ?? 'react') === 'react' ? ($r['emoji'] ?? '❤️') : null, $sender);
        } elseif (isset($e['read'])) {
            yield new InboundStatus('read', $e['read']['mid'] ?? null, userId: $sender, watermarkMs: isset($e['read']['watermark']) ? (int) $e['read']['watermark'] : null);
        } elseif (isset($e['delivery'])) {
            yield new InboundStatus('delivered', userId: $sender, watermarkMs: (int) ($e['delivery']['watermark'] ?? 0));
        }
    }

    protected function comment(string $field, array $v): ?InboundMessage
    {
        if (! in_array($field, ['feed', 'pages_feed'], true) || ($v['item'] ?? '') !== 'comment' || ($v['verb'] ?? '') !== 'add') {
            return null;
        }
        $from = (string) ($v['from']['id'] ?? '');

        return $from === $this->accountId() || $from === '' ? null : new InboundMessage(
            userId: $from, externalId: (string) $v['comment_id'], text: $v['message'] ?? '', name: $v['from']['name'] ?? null,
            at: isset($v['created_time']) ? Carbon::createFromTimestamp((int) $v['created_time']) : null,
            kind: 'comment', threadId: ($v['post_id'] ?? '').':'.$from, subject: 'Komentar di postingan', meta: ['post_id' => $v['post_id'] ?? null],
        );
    }
}
