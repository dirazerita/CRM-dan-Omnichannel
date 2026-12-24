<?php

namespace App\Services;

use App\Models\Contact;
use App\Models\LoyaltyTier;
use App\Models\LoyaltyTransaction;
use App\Models\Order;
use App\Models\Reward;
use App\Support\Tenant;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class Loyalty
{
    public static function on(): bool
    {
        return (bool) Tenant::setting('loyalty.on', false);
    }

    public static function add(?Contact $c, int $points, string $why, ?Order $o = null, ?Reward $r = null): void
    {
        if (! $c || $points === 0) {
            return;
        }
        LoyaltyTransaction::create(['contact_id' => $c->id, 'order_id' => $o?->id, 'reward_id' => $r?->id, 'points' => $points, 'description' => $why]);
        Contact::where('id', $c->id)->update(['points' => DB::raw('points + '.$points)]);
        $c->refresh();
    }

    public static function earn(Order $o): int
    {
        if (! self::on() || ! $o->contact) {
            return 0;
        }
        $per = max(1, (int) Tenant::setting('loyalty.rupiah_per_point', 10000));
        $points = (int) floor(($o->total - $o->shipping_cost) / $per * (float) ($o->contact->tier?->multiplier ?? 1));
        self::add($o->contact, $points, 'Belanja '.$o->number, $o);
        self::updateTier($o->contact);

        return $points;
    }

    public static function updateTier(Contact $c): void
    {
        $t = LoyaltyTier::where('min_spend', '<=', $c->orders_total)->orderByDesc('min_spend')->first();
        if ($t && $t->id !== $c->loyalty_tier_id) {
            $c->update(['loyalty_tier_id' => $t->id]);
            Timelines::add($c, 'loyalty', 'Naik ke tingkat '.$t->name);
        }
    }

    public static function pointValue(): int
    {
        return max(0, (int) Tenant::setting('loyalty.point_value', 100));
    }

    public static function redeem(Contact $c, Reward $r): void
    {
        DB::transaction(function () use ($c, $r) {
            $c = Contact::lockForUpdate()->findOrFail($c->id);
            $r = Reward::lockForUpdate()->findOrFail($r->id);
            if (! $r->is_active || ($r->stock !== null && $r->stock < 1)) {
                throw new RuntimeException('Hadiah sedang tidak tersedia.');
            }
            if ($c->points < $r->points) {
                throw new RuntimeException('Poin belum cukup.');
            }
            if ($r->stock !== null) {
                $r->decrement('stock');
            }
            self::add($c, -$r->points, 'Tukar '.$r->name, null, $r);
        });
    }
}
