<?php

namespace App\Services;

use App\Ai\AgentRunner;
use App\Models\Conversation;
use App\Models\Flow;
use App\Models\Message;
use App\Omni\Outbound;
use App\Support\BusinessHours;
use App\Support\Template;
use App\Support\Tenant;

/** Menentukan siapa yang menjawab: alur bot, agen AI, atau manusia. */
class BotDispatcher
{
    public static function handle(Conversation $c, Message $m, bool $isNew): bool
    {
        $noBot = ! empty($c->channel->def()['no_bot']);
        if ($noBot || in_array($c->kind, ['comment', 'review', 'group'], true)) {
            return false;
        }
        if ($c->assignee_id && ! $c->bot_state) {
            self::away($c, $isNew);

            return false;
        }
        if ($c->bot_state && FlowEngine::resume($c, $m)) {
            return true;
        }
        if ($flow = self::matchFlow($c, $m, $isNew)) {
            FlowEngine::start($c, $flow, $m);

            return true;
        }
        $agent = $c->channel->aiAgent;
        if ($c->bot_active && $agent?->is_active && self::onDuty($agent->schedule)) {
            return AgentRunner::reply($c, $m, $agent);
        }
        if ($isNew && ($hello = Tenant::setting('inbox.welcome')) && BusinessHours::isOpen()) {
            Outbound::send($c, ['body' => Template::render($hello, ['contact' => $c->contact, 'conversation' => $c])], ['sender_type' => 'bot']);
            self::keepWaiting($c, $m);
        }
        self::away($c, $isNew);

        return false;
    }

    public static function onDuty(string $schedule): bool
    {
        return match ($schedule) {
            'open' => BusinessHours::isOpen(), 'closed' => ! BusinessHours::isOpen(), 'off' => false, default => true,
        };
    }

    private static function matchFlow(Conversation $c, Message $m, bool $isNew): ?Flow
    {
        $flows = Flow::where('is_active', true)->whereNotNull('graph')->where(fn ($q) => $q->whereNull('channel_id')->orWhere('channel_id', $c->channel_id))->orderBy('id')->get();
        $text = (string) $m->body;
        foreach ($flows->where('trigger', 'keyword') as $f) {
            foreach (array_filter(array_map('trim', explode(',', (string) $f->keywords))) as $k) {
                if (Automation::containsWord($text, $k)) {
                    return $f;
                }
            }
        }
        if ($isNew) {
            if ($c->channel->flow_id && ($f = $flows->firstWhere('id', $c->channel->flow_id))) {
                return $f;
            }
            if ($c->referral && ($f = $flows->firstWhere('trigger', 'ad'))) {
                return $f;
            }
            if ($f = $flows->firstWhere('trigger', 'new')) {
                return $f;
            }
        }
        if (! BusinessHours::isOpen()) {
            return $isNew ? $flows->firstWhere('trigger', 'closed') : null;
        }

        return null;
    }

    /** Balasan di luar jam kerja, paling banyak sekali per 6 jam. */
    private static function away(Conversation $c, bool $isNew): void
    {
        $text = Tenant::setting('inbox.away');
        if (! $text || BusinessHours::isOpen()) {
            return;
        }
        $sent = $c->messages()->where('sender_type', 'bot')->where('payload->away', true)->where('created_at', '>', now()->subHours(6))->exists();
        if (! $sent) {
            $last = $c->messages()->where('direction', 'in')->latest('id')->first();
            Outbound::send($c, ['body' => Template::render($text, ['contact' => $c->contact, 'conversation' => $c]), 'payload' => ['away' => true]], ['sender_type' => 'bot']);
            self::keepWaiting($c, $last);
        }
    }

    /** Sapaan otomatis tidak dihitung sebagai jawaban: pelanggan tetap menunggu manusia. */
    private static function keepWaiting(Conversation $c, ?Message $m): void
    {
        $c->refresh();
        $c->fill(['waiting_since' => $m?->created_at ?? now(), 'unread_count' => max(1, $c->unread_count)] + ($m ? ['last_preview' => $m->preview(), 'last_direction' => 'in'] : []));
        Sla::startWaiting($c);
        $c->save();
    }

    public static function handoff(Conversation $c, string $reason, ?string $summary = null): void
    {
        $c->update(['bot_active' => false, 'bot_state' => null, 'waiting_since' => $c->waiting_since ?? now(), 'unread_count' => max(1, $c->unread_count), 'summary' => $summary ?: $c->summary]);
        Sla::startWaiting($c);
        $c->save();
        Router::system($c, 'Diserahkan ke manusia: '.$reason);
        Router::assignAutomatically($c);
        if (! $c->assignee_id) {
            Notifier::conversation($c, $c->contact->name.' butuh dibantu manusia', $reason);
        }
    }
}
