<?php

namespace App\Services;

use App\Models\Contact;
use App\Models\MessageTemplate;
use App\Models\Sequence;
use App\Models\SequenceEnrollment;
use App\Omni\Outbound;
use App\Support\Template;
use Carbon\Carbon;

/** Rangkaian pesan bertahap yang berhenti sendiri saat pelanggan membalas. */
class Sequences
{
    public static function enroll(Sequence $s, Contact $c): ?SequenceEnrollment
    {
        if (! $s->is_active || ! $s->steps || ! $c->canReceiveMarketing() || SequenceEnrollment::where('sequence_id', $s->id)->where('contact_id', $c->id)->where('status', 'active')->exists()) {
            return null;
        }

        return SequenceEnrollment::create(['sequence_id' => $s->id, 'contact_id' => $c->id, 'step' => 0, 'next_at' => self::when($s->steps[0])]);
    }

    private static function when(array $step): Carbon
    {
        return Quiet::after(now()->addDays((int) ($step['days'] ?? 0))->addHours((int) ($step['hours'] ?? 0)));
    }

    public static function stopOnReply(Contact $c): void
    {
        SequenceEnrollment::where('contact_id', $c->id)->where('status', 'active')->whereHas('sequence', fn ($q) => $q->where('stop_on_reply', true))->update(['status' => 'stopped', 'stop_reason' => 'pelanggan membalas', 'next_at' => null]);
    }

    public static function stopAll(Contact $c, string $why): void
    {
        SequenceEnrollment::where('contact_id', $c->id)->where('status', 'active')->update(['status' => 'stopped', 'stop_reason' => $why, 'next_at' => null]);
    }

    public static function run(): int
    {
        $n = 0;
        foreach (SequenceEnrollment::where('status', 'active')->where('next_at', '<=', now())->with('sequence.channel', 'contact')->limit(200)->get() as $e) {
            $s = $e->sequence;
            $step = $s->steps[$e->step] ?? null;
            if (! $step || ! $s->is_active || ! $e->contact->canReceiveMarketing()) {
                $e->update(['status' => $step ? 'stopped' : 'done', 'stop_reason' => $step ? 'tidak aktif atau berhenti berlangganan' : null, 'next_at' => null]);

                continue;
            }
            $ch = $s->channel ?? Actions::defaultChannel($e->contact);
            $c = $ch ? Outbound::conversationFor($e->contact, $ch) : null;
            if (! $c) {
                $e->update(['status' => 'stopped', 'stop_reason' => 'tidak ada kanal', 'next_at' => null]);

                continue;
            }
            $t = ! empty($step['template_id']) ? MessageTemplate::find($step['template_id']) : null;
            $ctx = ['contact' => $e->contact, 'conversation' => $c];
            if ($t) {
                $vars = array_map(fn ($v) => Template::render((string) $v, $ctx), $step['vars'] ?? $t->examples ?? []);
                Outbound::send($c, ['body' => $t->render($vars), 'payload' => ['template' => ['name' => $t->name, 'language' => $t->language, 'vars' => $vars]]], ['sender_type' => 'bot']);
            } else {
                Outbound::send($c, ['body' => Template::render($step['body'] ?? '', $ctx)], ['sender_type' => 'bot']);
            }
            $next = $s->steps[$e->step + 1] ?? null;
            $e->update(['step' => $e->step + 1, 'status' => $next ? 'active' : 'done', 'next_at' => $next ? self::when($next) : null]);
            $n++;
        }

        return $n;
    }
}
