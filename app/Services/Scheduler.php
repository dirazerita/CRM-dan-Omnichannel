<?php

namespace App\Services;

use App\Models\Channel;
use App\Models\Contact;
use App\Models\CustomReport;
use App\Models\Task;
use App\Models\WebhookLog;
use App\Models\Workspace;
use App\Omni\ChannelTypes;
use App\Omni\Inbound;
use App\Omni\Outbound;
use App\Support\Tenant;
use Illuminate\Support\Facades\Cache;

/** Pekerjaan berkala. Satu baris cron tiap menit sudah cukup. */
class Scheduler
{
    public static function minute(): array
    {
        $log = [];
        foreach (Workspace::all() as $ws) {
            Tenant::run($ws, function () use (&$log, $ws) {
                foreach ([
                    'pesan' => fn () => Outbound::runDue(),
                    'otomasi' => fn () => Automation::runPending(),
                    'broadcast' => fn () => Campaigns::run(),
                    'rangkaian' => fn () => Sequences::run(),
                    'sla' => fn () => Sla::check(),
                    'percakapan' => fn () => Conversations::housekeeping(),
                    'tugas' => fn () => self::taskReminders(),
                    'kanal' => fn () => self::poll(),
                    'marketplace' => fn () => Marketplace::run(),
                    'toko' => fn () => \App\Integrations\Shops::run(),
                    'webhook' => fn () => WebhookSender::retry(),
                    'booking' => fn () => Bookings::remind(),
                    'langganan' => fn () => Subscriptions::run(),
                    'tagihan' => fn () => Orders::chase(),
                    'telepon' => fn () => \App\Voice\Switchboard::housekeeping(),
                    'lonjakan' => fn () => self::surge(),
                ] as $name => $job) {
                    try {
                        $n = $job();
                        if (is_int($n) && $n > 0) {
                            $log[] = "{$ws->name}: {$name} {$n}";
                        }
                    } catch (\Throwable $e) {
                        report($e);
                        $log[] = "{$ws->name}: {$name} gagal, {$e->getMessage()}";
                    }
                }
            });
        }
        Cache::put('cron_at', now()->toIso8601String(), 86400 * 7);

        return $log;
    }

    public static function daily(): void
    {
        foreach (Workspace::all() as $ws) {
            Tenant::run($ws, function () {
                foreach ([
                    fn () => self::birthdays(), fn () => self::refreshTokens(), fn () => RepeatSales::scan(), fn () => self::health(), fn () => self::mailReports(),
                    fn () => WebhookLog::where('created_at', '<', now()->subDays(14))->delete(),
                ] as $job) {
                    try {
                        $job();
                    } catch (\Throwable $e) {
                        report($e);
                    }
                }
            });
        }
    }

    /** Beri tahu supervisor saat keluhan mendadak jauh lebih banyak dari biasanya. */
    private static function surge(): int
    {
        if (now()->minute % 10 !== 0 && ! app()->runningUnitTests()) {
            return 0;
        }
        $bad = fn ($from, $to) => \App\Models\Conversation::where('sentiment', 'negatif')->whereBetween('last_inbound_at', [$from, $to])->count();
        $now = $bad(now()->subHour(), now());
        $usual = $bad(now()->subDays(8), now()->subDay()) / (7 * 24);
        if ($now < 5 || $now < 3 * $usual || ! Cache::add('lonjakan:'.Tenant::id(), 1, 6 * 3600)) {
            return 0;
        }
        Notifier::managers('Keluhan melonjak', $now.' percakapan bernada negatif dalam satu jam terakhir. Biasanya '.str_replace('.', ',', (string) round($usual, 1)).'.', route('inbox'));

        return 1;
    }

    private static function taskReminders(): int
    {
        $list = Task::whereNull('done_at')->whereNull('reminded_at')->whereNotNull('user_id')->whereNotNull('due_at')->whereNotNull('remind_minutes')->where('due_at', '<=', now()->addDay())->get()
            ->filter(fn ($t) => $t->due_at->copy()->subMinutes($t->remind_minutes ?? 0)->isPast());
        foreach ($list as $t) {
            $t->update(['reminded_at' => now()]);
            Notifier::send($t->user_id, Task::TYPES[$t->type].': '.$t->title, 'Jadwal '.waktu($t->due_at), route('tasks.index'));
        }

        return $list->count();
    }

    private static function poll(): int
    {
        $n = 0;
        foreach (Channel::where('is_active', true)->where('is_demo', false)->get()->filter(fn ($c) => ! empty(ChannelTypes::get($c->type)['poll'])) as $c) {
            try {
                $n += Inbound::process($c, $c->driver()->poll());
                $c->update(['last_checked_at' => now(), 'status' => 'connected', 'status_note' => null]);
            } catch (\Throwable $e) {
                $c->update(['last_checked_at' => now(), 'status' => 'error', 'status_note' => mb_substr($e->getMessage(), 0, 300)]);
            }
        }

        return $n;
    }

    private static function birthdays(): void
    {
        $d = now(tz());
        Contact::whereMonth('birthday', $d->month)->whereDay('birthday', $d->day)->whereNull('blocked_at')->limit(1000)->get()->each(fn ($c) => EventBus::fire('contact.birthday', ['contact' => $c]));
    }

    private static function refreshTokens(): void
    {
        foreach (Channel::where('is_demo', false)->whereIn('type', ['instagram'])->get() as $c) {
            ChannelTypes::realDriver($c)->refreshToken();
        }
    }

    /** Token yang umurnya pendek diperbarui tiap tiga jam. */
    public static function shortTokens(): void
    {
        foreach (Workspace::all() as $ws) {
            Tenant::run($ws, function () {
                foreach (Channel::where('is_demo', false)->whereIn('type', ['tiktok', 'shopee', 'x', 'microsoft365', 'google_review'])->get() as $c) {
                    try {
                        ChannelTypes::realDriver($c)->refreshToken();
                    } catch (\Throwable $e) {
                        report($e);
                    }
                }
            });
        }
    }

    /** Skor kesehatan pelanggan 0-100 dari belanja, interaksi, dan keluhan. */
    private static function health(): void
    {
        Contact::where('orders_count', '>', 0)->chunkById(300, function ($rows) {
            foreach ($rows as $c) {
                $s = 50;
                $days = $c->last_order_at?->diffInDays(now()) ?? 999;
                $s += $days < 30 ? 25 : ($days < 90 ? 10 : ($days < 180 ? -10 : -25));
                $s += min(15, $c->orders_count * 3);
                $s += $c->last_inbound_at?->gt(now()->subDays(30)) ? 10 : 0;
                $s -= 10 * $c->tickets()->whereNotIn('status', ['resolved', 'closed'])->count();
                $s -= $c->conversations()->where('sentiment', 'negatif')->where('updated_at', '>', now()->subDays(60))->exists() ? 15 : 0;
                Contact::where('id', $c->id)->update(['health' => max(0, min(100, $s))]);
            }
        });
    }

    private static function mailReports(): void
    {
        foreach (CustomReport::whereNotNull('email_to')->whereNotNull('frequency')->get() as $r) {
            $due = match ($r->frequency) {
                'daily' => true, 'weekly' => now(tz())->dayOfWeekIso === 1, 'monthly' => now(tz())->day === 1, default => false,
            };
            if ($due && ! $r->last_sent_at?->isToday()) {
                Reports::mail($r);
                $r->update(['last_sent_at' => now()]);
            }
        }
    }
}
