<?php

namespace App\Services;

use App\Models\Conversation;
use App\Models\Survey;

class Conversations
{
    public static function resolve(Conversation $c, array $data = [], bool $byAi = false): void
    {
        if ($c->status === 'resolved') {
            return;
        }
        Sla::stopWaiting($c);
        $c->fill(['status' => 'resolved', 'resolved_at' => now(), 'resolved_by' => auth()->id(), 'resolved_by_ai' => $byAi, 'bot_state' => null, 'unread_count' => 0, 'snoozed_until' => null] + array_intersect_key($data, ['closing_category' => 1, 'closing_note' => 1]));
        $c->sentiment = Sentiment::ofConversation($c);
        $c->save();
        Router::system($c, $byAi ? 'Diselesaikan oleh AI' : 'Percakapan selesai'.(! empty($data['closing_category']) ? ': '.$data['closing_category'] : ''));
        if ($s = Survey::where('trigger', 'conversation.resolved')->where('is_active', true)->first()) {
            Surveys::send($s, $c->contact, $c);
        }
        EventBus::fire('conversation.resolved', ['conversation' => $c]);
    }

    public static function reopen(Conversation $c): void
    {
        $c->update(['status' => 'open', 'resolved_at' => null, 'snoozed_until' => null, 'reopen_count' => $c->reopen_count + 1]);
        Router::system($c, 'Percakapan dibuka lagi');
    }

    /** Bangunkan percakapan yang ditunda dan tutup yang sudah lama diam. */
    public static function housekeeping(): void
    {
        foreach (Conversation::where('status', 'snoozed')->where('snoozed_until', '<=', now())->limit(200)->get() as $c) {
            $c->update(['status' => 'open', 'snoozed_until' => null]);
            Router::system($c, 'Waktu tunda habis');
            Notifier::send($c->assignee_id, 'Waktunya menindaklanjuti '.$c->contact->name, $c->last_preview, route('inbox', ['c' => $c->id]));
        }
        $hours = (int) \App\Support\Tenant::setting('inbox.auto_close_hours', 0);
        if ($hours > 0) {
            foreach (Conversation::where('status', 'open')->where('last_direction', 'out')->where('last_message_at', '<', now()->subHours($hours))->limit(100)->get() as $c) {
                self::resolve($c, ['closing_note' => 'Ditutup otomatis karena tidak ada balasan']);
            }
        }
        $wait = (int) \App\Support\Tenant::setting('inbox.unanswered_minutes', 30);
        foreach (Conversation::where('status', 'open')->whereNotNull('waiting_since')->whereBetween('waiting_since', [now()->subMinutes($wait + 60), now()->subMinutes($wait)])->limit(100)->get() as $c) {
            $custom = $c->custom ?? [];
            if (($custom['unanswered_at'] ?? null) !== $c->waiting_since->toIso8601String()) {
                $c->update(['custom' => array_merge($custom, ['unanswered_at' => $c->waiting_since->toIso8601String()])]);
                EventBus::fire('conversation.unanswered', ['conversation' => $c]);
            }
        }
    }
}
