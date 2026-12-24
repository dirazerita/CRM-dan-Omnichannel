<?php

namespace App\Services;

use App\Models\OutgoingWebhook;
use App\Models\WebhookDelivery;
use App\Support\SafeHttp;
use App\Support\Tenant;

/** Webhook keluar bertanda tangan; format Slack, Discord, atau Telegram untuk notifikasi tim. */
class WebhookSender
{
    public static function queue(string $event, array $ctx): void
    {
        $hooks = OutgoingWebhook::where('is_active', true)->get()->filter(fn ($h) => in_array($event, $h->events ?? [], true) || in_array('*', $h->events ?? [], true));
        if ($hooks->isEmpty()) {
            return;
        }
        $payload = EventBus::payload($event, $ctx);
        $ws = Tenant::id();
        foreach ($hooks as $h) {
            $d = WebhookDelivery::create(['outgoing_webhook_id' => $h->id, 'event' => $event, 'payload' => $payload]);
            $run = fn () => Tenant::run($ws, fn () => self::deliver($d));
            app()->runningInConsole() ? $run() : defer($run)->always();
        }
    }

    public static function deliver(WebhookDelivery $d): void
    {
        $h = $d->hook;
        $d->increment('attempts');
        try {
            $body = match ($h->format) {
                'slack' => json_encode(['text' => self::sentence($d->payload)]),
                'discord' => json_encode(['content' => self::sentence($d->payload)]),
                default => json_encode($d->payload),
            };
            $headers = $h->format === 'json' ? ['X-Event' => $d->event, 'X-Signature' => hash_hmac('sha256', $body, (string) $h->secret)] : [];
            $r = SafeHttp::to($h->url)->withHeaders($headers)->withBody($body, 'application/json')->post($h->url);
            $d->update(['status' => $r->successful() ? 'done' : ($d->attempts >= 5 ? 'failed' : 'retry'), 'code' => $r->status(), 'error' => null]);
        } catch (\Throwable $e) {
            $d->update(['status' => $d->attempts >= 5 ? 'failed' : 'retry', 'error' => mb_substr($e->getMessage(), 0, 300)]);
        }
    }

    private static function sentence(array $p): string
    {
        $s = EventBus::EVENTS[$p['event']] ?? $p['event'];
        $who = $p['contact']['name'] ?? null;
        $what = $p['message']['text'] ?? $p['deal']['title'] ?? $p['ticket']['subject'] ?? $p['order']['number'] ?? null;

        return $s.($who ? ' - '.$who : '').($what ? ': '.mb_substr($what, 0, 200) : '');
    }

    public static function retry(): void
    {
        WebhookDelivery::whereIn('status', ['retry', 'pending'])->where('updated_at', '<', now()->subMinutes(2))->whereHas('hook')->limit(50)->get()->each(fn ($d) => self::deliver($d));
    }
}
