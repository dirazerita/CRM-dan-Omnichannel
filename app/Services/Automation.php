<?php

namespace App\Services;

use App\Models\AutomationLog;
use App\Models\AutomationRule;
use App\Models\PendingAction;
use App\Support\BusinessHours;

/** Mesin otomasi: kejadian, syarat, aksi. */
class Automation
{
    /** kunci => [label, jenis] */
    public const FIELDS = [
        'message' => ['Isi pesan', 'text'], 'channel' => ['Kanal', 'channel'], 'contact_tag' => ['Label kontak', 'tag'], 'contact_source' => ['Sumber kontak', 'text'], 'contact_city' => ['Kota', 'text'],
        'contact_score' => ['Skor lead', 'number'], 'lifecycle' => ['Tahap pelanggan', 'lifecycle'], 'hours' => ['Jam kerja', 'hours'], 'assignee' => ['Sudah ada petugas', 'bool'], 'priority' => ['Prioritas', 'priority'],
        'sentiment' => ['Sentimen', 'sentiment'], 'deal_value' => ['Nilai deal', 'number'], 'deal_stage' => ['Tahap deal', 'stage'], 'order_total' => ['Total pesanan', 'number'], 'ticket_category' => ['Kategori tiket', 'text'],
        'survey_score' => ['Nilai survei', 'number'], 'tag_added' => ['Label yang ditambahkan', 'text'], 'data' => ['Data webhook (JSON)', 'text'],
    ];

    public const OPS = ['contains' => 'mengandung salah satu', 'is' => 'sama dengan', 'not' => 'bukan', 'gte' => 'minimal', 'lte' => 'maksimal'];

    public static function handle(string $event, array $ctx): void
    {
        $ctx['event'] = $event;
        foreach (AutomationRule::where('event', $event)->where('is_active', true)->orderBy('id')->get() as $rule) {
            if (! self::matches($rule, $ctx)) {
                continue;
            }
            $contact = $ctx['contact'] ?? null;
            if ($rule->once_per_contact && $contact && AutomationLog::where('automation_rule_id', $rule->id)->where('contact_id', $contact->id)->exists()) {
                continue;
            }
            if ($rule->delay_minutes > 0) {
                AutomationLog::create(['automation_rule_id' => $rule->id, 'contact_id' => $contact?->id, 'status' => 'waiting', 'detail' => 'Menunggu '.$rule->delay_minutes.' menit']);
                PendingAction::create(['kind' => 'automation', 'run_at' => now()->addMinutes($rule->delay_minutes), 'payload' => ['rule' => $rule->id, 'ids' => self::ids($ctx)]]);

                continue;
            }
            self::execute($rule, $ctx);
        }
    }

    public static function execute(AutomationRule $rule, array $ctx): AutomationLog
    {
        $lines = [];
        $status = 'done';
        foreach ($rule->actions ?? [] as $a) {
            try {
                $lines[] = Actions::run($a['type'], $a['value'] ?? null, $ctx);
            } catch (\Throwable $e) {
                report($e);
                $status = 'error';
                $lines[] = (Actions::LIST[$a['type']][0] ?? $a['type']).' gagal: '.$e->getMessage();
            }
        }
        $rule->update(['run_count' => $rule->run_count + 1, 'last_run_at' => now()]);

        return AutomationLog::create(['automation_rule_id' => $rule->id, 'contact_id' => $ctx['contact']->id ?? null, 'status' => $status, 'detail' => implode("\n", $lines)]);
    }

    public static function matches(AutomationRule $rule, array $ctx): bool
    {
        $conds = $rule->conditions ?? [];
        if (! $conds) {
            return true;
        }
        $results = array_map(fn ($c) => self::check($c['field'] ?? '', $c['op'] ?? 'is', $c['value'] ?? '', $ctx), $conds);

        return $rule->match === 'any' ? in_array(true, $results, true) : ! in_array(false, $results, true);
    }

    public static function check(string $field, string $op, mixed $value, array $ctx): bool
    {
        $c = $ctx['contact'] ?? null;
        $conv = $ctx['conversation'] ?? null;
        $actual = match ($field) {
            'message' => $ctx['message']->body ?? '', 'channel' => $conv?->channel?->type, 'contact_tag' => $c?->tags()->pluck('name')->all() ?? [], 'contact_source' => $c?->source, 'contact_city' => $c?->city,
            'contact_score' => $c?->score, 'lifecycle' => $c?->lifecycle_stage_id, 'hours' => BusinessHours::isOpen() ? 'open' : 'closed', 'assignee' => $conv?->assignee_id ? '1' : '0', 'priority' => $conv?->priority ?? ($ctx['ticket']->priority ?? null),
            'sentiment' => isset($ctx['message']->body) ? Sentiment::of((string) $ctx['message']->body) : $conv?->sentiment, 'deal_value' => $ctx['deal']->value ?? null, 'deal_stage' => $ctx['deal']->stage_id ?? null, 'order_total' => $ctx['order']->total ?? null, 'ticket_category' => $ctx['ticket']->category ?? null,
            'survey_score' => $ctx['data']['score'] ?? null, 'tag_added' => $ctx['data']['tag'] ?? null, 'data' => json_encode($ctx['data'] ?? []),
            default => str_starts_with($field, 'var.') ? ($ctx['vars'][substr($field, 4)] ?? '') : null,
        };
        if (is_array($actual)) {
            $has = in_array(mb_strtolower((string) $value), array_map('mb_strtolower', $actual), true);

            return $op === 'not' ? ! $has : $has;
        }
        $a = mb_strtolower(trim((string) $actual));
        $v = mb_strtolower(trim((string) $value));

        return match ($op) {
            'contains' => collect(explode(',', $v))->map(fn ($x) => trim($x))->filter()->contains(fn ($x) => self::containsWord($a, $x)),
            'not' => $a !== $v,
            'gte' => $actual !== null && (float) $actual >= (float) $value,
            'lte' => $actual !== null && (float) $actual <= (float) $value,
            default => $a === $v,
        };
    }

    /** Cocok per kata, supaya "hai" tidak terpicu oleh "bahai". */
    public static function containsWord(string $text, string $word): bool
    {
        return (bool) preg_match('/(?<![\p{L}\p{N}])'.preg_quote($word, '/').'(?![\p{L}\p{N}])/iu', $text);
    }

    public static function ids(array $ctx): array
    {
        $out = ['event' => $ctx['event'] ?? null, 'data' => $ctx['data'] ?? null];
        foreach (['contact', 'conversation', 'message', 'deal', 'ticket', 'order', 'booking'] as $k) {
            if (! empty($ctx[$k])) {
                $out[$k] = $ctx[$k]->id;
            }
        }

        return $out;
    }

    public static function load(array $ids): array
    {
        $ctx = ['event' => $ids['event'] ?? null, 'data' => $ids['data'] ?? null];
        $map = ['contact' => \App\Models\Contact::class, 'conversation' => \App\Models\Conversation::class, 'message' => \App\Models\Message::class, 'deal' => \App\Models\Deal::class, 'ticket' => \App\Models\Ticket::class, 'order' => \App\Models\Order::class, 'booking' => \App\Models\Booking::class];
        foreach ($map as $k => $class) {
            if (! empty($ids[$k]) && ($m = $class::find($ids[$k]))) {
                $ctx[$k] = $m;
            }
        }

        return $ctx;
    }

    /** Aksi tertunda dari otomasi, alur bot, dan survei. */
    public static function runPending(): int
    {
        $n = 0;
        foreach (PendingAction::where('status', 'pending')->where('run_at', '<=', now())->orderBy('run_at')->limit(200)->get() as $p) {
            if (! PendingAction::where('id', $p->id)->where('status', 'pending')->update(['status' => 'running'])) {
                continue;
            }
            try {
                match ($p->kind) {
                    'automation' => ($r = AutomationRule::find($p->payload['rule'])) && $r->is_active ? self::execute($r, self::load($p->payload['ids'])) : null,
                    'flow' => FlowEngine::resumeDelayed($p->payload),
                    'survey' => Surveys::sendPending($p->payload),
                    default => null,
                };
                $p->update(['status' => 'done']);
            } catch (\Throwable $e) {
                report($e);
                $p->update(['status' => 'error', 'error' => mb_substr($e->getMessage(), 0, 500)]);
            }
            $n++;
        }

        return $n;
    }
}
