<?php

namespace App\Services;

use App\Models\Contact;
use App\Models\Order;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\Workspace;
use App\Omni\Outbound;
use App\Support\Quota;
use App\Support\Tenant;
use Illuminate\Support\Carbon;

/** Tagihan berkala. Tiap jatuh tempo dibuatkan pesanan, lalu tautan bayarnya dikirim di chat. */
class Subscriptions
{
    public static function total(array $items): float
    {
        return array_sum(array_map(fn ($i) => (float) $i['qty'] * (float) $i['price'], $items));
    }

    /** Tanggal ke-n dihitung dari tanggal mulai, supaya tanggal 31 tidak bergeser setelah Februari. */
    public static function dateOf(Subscription $s, int $n): Carbon
    {
        $k = $n * $s->every;

        return match ($s->unit) {
            'week' => $s->starts_on->copy()->addWeeks($k), 'year' => $s->starts_on->copy()->addYearsNoOverflow($k), default => $s->starts_on->copy()->addMonthsNoOverflow($k),
        };
    }

    public static function run(): int
    {
        // Tagihan keluar di jam kerja, bukan tengah malam.
        if (Quiet::active()) {
            return 0;
        }
        $n = AutoCharge::remind() + AutoCharge::retry();
        foreach (Subscription::where('status', 'active')->whereDate('next_on', '<=', now(tz())->toDateString())->with('contact')->limit(50)->get() as $s) {
            $n += self::bill($s) ? 1 : 0;
        }

        return $n;
    }

    public static function bill(Subscription $s): ?Order
    {
        $due = $s->next_on;
        if ($s->ends_on && $due->gt($s->ends_on)) {
            $s->update(['status' => 'ended', 'next_on' => null]);

            return null;
        }
        $next = self::dateOf($s, $s->cycles + 1);
        // Majukan jadwal dulu. Bila cron berjalan ganda, hanya satu yang berhasil menagih.
        $mine = Subscription::where('id', $s->id)->where('cycles', $s->cycles)->where('status', 'active')->update(['cycles' => $s->cycles + 1, 'next_on' => $s->ends_on && $next->gt($s->ends_on) ? null : $next->toDateString(), 'status' => $s->ends_on && $next->gt($s->ends_on) ? 'ended' : 'active']);
        if (! $mine) {
            return null;
        }
        try {
            $o = Orders::create($s->contact, $s->items, ['trusted' => true, 'source' => 'langganan', 'subscription_id' => $s->id, 'loose' => true, 'note' => $s->name.', periode '.$due->locale('id')->translatedFormat('j F Y')]);
        } catch (\Throwable $e) {
            report($e);
            $s->update(['cycles' => $s->cycles, 'next_on' => $due, 'status' => 'paused']);
            Notifier::managers('Langganan '.$s->name.' dijeda', 'Tagihan untuk '.$s->contact?->name.' tidak bisa dibuat: '.$e->getMessage(), route('subscriptions.index'));

            return null;
        }
        $s->refresh();
        if (AutoCharge::usable($s, $o->total)) {
            $s->update(['charge_tries' => 0, 'charge_at' => null]);
            AutoCharge::collect($o, $s);
        } else {
            self::send($o, $s);
        }

        return $o;
    }

    private static function send(Order $o, Subscription $s): void
    {
        $ch = $o->contact ? Actions::defaultChannel($o->contact) : null;
        if (! $ch) {
            Notifier::managers('Tagihan '.$o->number.' perlu dikirim', $o->contact?->name.' belum punya kanal chat. Salin tautan tagihannya.', route('orders.show', $o));

            return;
        }
        $c = Outbound::conversationFor($o->contact, $ch);
        $o->update(['conversation_id' => $c->id]);
        $m = Outbound::send($c, ['body' => "Tagihan {$s->name}\n{$o->number}, total ".rupiah($o->total)."\n\nLihat rincian dan bayar di sini:\n".$o->url()], ['sender_type' => 'bot']);
        if ($m && $m->fresh()->status === 'failed') {
            Notifier::managers('Tagihan '.$o->number.' gagal terkirim', (string) $m->fresh()->error, route('orders.show', $o));
        }
    }

    /** Tagihan paket ruang kerja yang lunas memperpanjang masa berlakunya. */
    public static function paid(Order $o): void
    {
        $s = $o->subscription;
        if ($s?->billed_workspace_id && $s->plan_id && ($w = Workspace::find($s->billed_workspace_id))) {
            $from = $w->plan_id === $s->plan_id && $w->plan_until?->isFuture() ? $w->plan_until->copy() : now(tz())->startOfDay();
            $w->update(['plan_id' => $s->plan_id, 'plan_until' => match ($s->unit) {
                'week' => $from->addWeeks($s->every), 'year' => $from->addYearsNoOverflow($s->every), default => $from->addMonthsNoOverflow($s->every),
            }]);
        }
    }

    /** Operator menagih ruang kerja lain lewat ruang kerjanya sendiri. */
    public static function forWorkspace(Workspace $w, Plan $p): Subscription
    {
        $owner = $w->users()->orderBy('workspace_user.id')->first();
        $c = Contact::firstOrCreate(['email' => $owner?->email ?? $w->slug.'@tanpa-email'], ['name' => $w->name, 'phone' => $owner?->phone, 'source' => 'paket']);
        Subscription::where('billed_workspace_id', $w->id)->where('status', 'active')->update(['status' => 'ended', 'next_on' => null]);
        $today = now(tz())->toDateString();

        return Subscription::create(['contact_id' => $c->id, 'name' => 'Paket '.$p->name.' untuk '.$w->name, 'items' => [['name' => 'Paket '.$p->name, 'qty' => 1, 'price' => $p->price]], 'amount' => $p->price, 'unit' => $p->unit, 'every' => 1, 'starts_on' => $today, 'next_on' => $today, 'billed_workspace_id' => $w->id, 'plan_id' => $p->id]);
    }

    /** @return array{mrr:float,active:int,due:float,late:float} */
    public static function stats(): array
    {
        $on = Subscription::where('status', 'active')->get();
        $open = fn () => Order::whereNotNull('subscription_id')->where('payment_status', 'unpaid')->where('status', '!=', 'cancelled');

        return ['mrr' => $on->sum(fn ($s) => $s->monthly()), 'active' => $on->count(), 'due' => (float) $open()->sum('total'), 'late' => (float) $open()->where('created_at', '<', now()->subDays(7))->sum('total')];
    }
}
