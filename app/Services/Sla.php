<?php

namespace App\Services;

use App\Models\Conversation;
use App\Models\SlaPolicy;
use App\Models\Ticket;
use App\Support\BusinessHours;

/** Batas waktu balas dan selesai, dihitung dalam jam kerja bila diminta. */
class Sla
{
    public static function policyFor(string $priority, ?int $channelId): ?SlaPolicy
    {
        return SlaPolicy::orderBy('position')->orderBy('id')->get()
            ->first(fn ($p) => (! $p->priority || $p->priority === $priority) && (! $p->channel_id || $p->channel_id === $channelId));
    }

    /** Pelanggan menunggu balasan: pasang tenggat. */
    public static function startWaiting(Conversation $c): void
    {
        if ($c->sla_due_at && ! $c->sla_breached) {
            return;
        }
        $p = self::policyFor($c->priority, $c->channel_id);
        $first = ! $c->first_response_at;
        $c->fill([
            'sla_policy_id' => $p?->id,
            'sla_type' => $p ? ($first ? 'first' : 'next') : null,
            'sla_due_at' => $p ? BusinessHours::addMinutes($c->waiting_since ?? now(), $first ? $p->first_response_minutes : $p->next_response_minutes, $p->business_hours_only) : null,
            'sla_breached' => false,
        ]);
    }

    public static function stopWaiting(Conversation $c): void
    {
        $c->fill(['waiting_since' => null, 'sla_due_at' => null, 'sla_type' => null]);
    }

    public static function applyToTicket(Ticket $t): void
    {
        $p = self::policyFor($t->priority, $t->conversation?->channel_id);
        $from = $t->created_at ?? now();
        $t->fill([
            'sla_policy_id' => $p?->id,
            'first_due_at' => $p && ! $t->first_response_at ? BusinessHours::addMinutes($from, $p->first_response_minutes, $p->business_hours_only) : $t->first_due_at,
            'resolve_due_at' => $p ? BusinessHours::addMinutes($from, $p->resolution_minutes, $p->business_hours_only) : null,
        ]);
    }

    /** Dipanggil tiap menit: tandai yang lewat dan eskalasi. */
    public static function check(): int
    {
        $n = 0;
        foreach (Conversation::where('sla_breached', false)->where('status', 'open')->whereNotNull('sla_due_at')->where('sla_due_at', '<', now())->with('slaPolicy', 'contact')->limit(200)->get() as $c) {
            $c->update(['sla_breached' => true]);
            $label = $c->sla_type === 'first' ? 'balasan pertama' : 'balasan berikutnya';
            Notifier::send($c->assignee_id, 'Batas waktu '.$label.' terlewat', $c->contact->name, route('inbox', ['c' => $c->id]), 'warning');
            if ($to = $c->slaPolicy?->escalate_to) {
                Notifier::send($to, 'Eskalasi: '.$c->contact->name.' belum dibalas', 'Batas waktu '.$label.' terlewat', route('inbox', ['c' => $c->id]), 'warning');
            }
            EventBus::fire('sla.breached', ['conversation' => $c]);
            $n++;
        }
        $late = Ticket::where('sla_breached', false)->whereNotIn('status', ['resolved', 'closed', 'waiting'])->where(fn ($q) => $q
            ->where(fn ($x) => $x->whereNull('first_response_at')->where('first_due_at', '<', now()))->orWhere('resolve_due_at', '<', now()))->with('slaPolicy')->limit(200)->get();
        foreach ($late as $t) {
            $t->update(['sla_breached' => true]);
            foreach (array_unique(array_filter([$t->assignee_id, $t->slaPolicy?->escalate_to])) as $u) {
                Notifier::send($u, 'Tiket '.$t->number.' melewati batas waktu', $t->subject, route('tickets.show', $t), 'warning');
            }
            EventBus::fire('sla.breached', ['ticket' => $t]);
            $n++;
        }

        return $n;
    }
}
