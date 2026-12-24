<?php

namespace App\Services;

use App\Models\Contact;
use App\Models\Conversation;
use App\Models\Order;
use App\Models\PendingAction;
use App\Models\Survey;
use App\Models\SurveyResponse;
use App\Models\Ticket;
use App\Omni\Outbound;
use Illuminate\Support\Str;

class Surveys
{
    public const TRIGGERS = ['manual' => 'Dikirim manual atau lewat otomasi', 'conversation.resolved' => 'Percakapan selesai', 'ticket.resolved' => 'Tiket selesai', 'order.completed' => 'Pesanan selesai'];

    public static function send(Survey $s, Contact $contact, ?Conversation $c = null, ?Ticket $t = null, ?Order $o = null, bool $now = false): ?SurveyResponse
    {
        // Jangan ganggu pelanggan yang baru saja ditanya.
        if (SurveyResponse::where('survey_id', $s->id)->where('contact_id', $contact->id)->where('created_at', '>', now()->subDays(7))->exists()) {
            return null;
        }
        if ($s->delay_minutes > 0 && ! $now) {
            PendingAction::create(['kind' => 'survey', 'run_at' => now()->addMinutes($s->delay_minutes), 'payload' => ['survey' => $s->id, 'contact' => $contact->id, 'conversation' => $c?->id, 'ticket' => $t?->id, 'order' => $o?->id]]);

            return null;
        }
        $r = SurveyResponse::create(['survey_id' => $s->id, 'token' => Str::random(32), 'contact_id' => $contact->id, 'conversation_id' => $c?->id, 'ticket_id' => $t?->id, 'order_id' => $o?->id, 'user_id' => $c?->assignee_id ?? $t?->assignee_id]);
        if (! $c && ($ch = Actions::defaultChannel($contact))) {
            $c = Outbound::conversationFor($contact, $ch);
        }
        if ($c) {
            Outbound::send($c, ['body' => $s->question, 'payload' => ['url_button' => ['title' => 'Beri nilai', 'url' => route('public.survey', $r->token)]]], ['sender_type' => 'system']);
        }

        return $r;
    }

    public static function sendPending(array $p): void
    {
        $s = Survey::find($p['survey']);
        $c = Contact::find($p['contact']);
        if ($s?->is_active && $c) {
            self::send($s, $c, Conversation::find($p['conversation'] ?? 0), Ticket::find($p['ticket'] ?? 0), Order::find($p['order'] ?? 0), true);
        }
    }

    public static function answer(SurveyResponse $r, int $score, ?string $comment): void
    {
        $r->update(['score' => $score, 'comment' => $comment ? mb_substr($comment, 0, 2000) : null, 'answered_at' => now()]);
        $low = $r->survey->type === 'nps' ? $score <= 6 : $score <= 2;
        Timelines::add($r->contact, 'survey', strtoupper($r->survey->type).' '.$score.($comment ? ': '.$comment : ''));
        if ($low) {
            Notifier::managers('Nilai rendah dari '.($r->contact?->name ?? 'pelanggan').': '.$score, $comment, $r->conversation_id ? route('inbox', ['c' => $r->conversation_id]) : route('surveys.index'));
        }
        EventBus::fire('survey.answered', ['contact' => $r->contact, 'conversation' => $r->conversation, 'data' => ['score' => $score, 'type' => $r->survey->type, 'comment' => $comment]]);
    }

    public static function nps($query): ?int
    {
        $all = (clone $query)->whereNotNull('score')->count();
        if (! $all) {
            return null;
        }
        $pro = (clone $query)->where('score', '>=', 9)->count();
        $con = (clone $query)->where('score', '<=', 6)->count();

        return (int) round(100 * ($pro - $con) / $all);
    }
}
