<?php

namespace App\Services;

use App\Models\Deal;
use App\Models\Order;
use App\Support\Tenant;

/** Cari pelanggan yang waktunya membeli lagi, dari jeda produk atau kebiasaan belanjanya, lalu buat deal. */
class RepeatSales
{
    /** @return list<array{contact:\App\Models\Contact,product:string,due:\Carbon\Carbon,value:float}> */
    public static function due(int $ahead = 3): array
    {
        $out = [];
        $orders = Order::where('payment_status', 'paid')->where('paid_at', '>', now()->subYear())->whereNotNull('contact_id')->with('items.product', 'contact')->latest('paid_at')->limit(3000)->get()->groupBy('contact_id');
        foreach ($orders as $list) {
            $last = $list->first();
            if (! $last->contact || ! $last->contact->canReceiveMarketing()) {
                continue;
            }
            $item = $last->items->first(fn ($i) => $i->product?->reorder_days);
            $days = $item?->product->reorder_days;
            if (! $days && $list->count() >= 3) {
                // Rata-rata jeda antar pesanan sebelumnya.
                $dates = $list->pluck('paid_at')->sort()->values();
                $days = (int) round($dates->first()->diffInDays($dates->last()) / ($dates->count() - 1));
            }
            if (! $days || $days < 5) {
                continue;
            }
            $due = $last->paid_at->copy()->addDays($days);
            if ($due->between(now()->subDays(14), now()->addDays($ahead))) {
                $out[] = ['contact' => $last->contact, 'product' => $item?->name ?? $last->items->first()?->name ?? 'pesanan', 'due' => $due, 'value' => $last->total];
            }
        }

        return $out;
    }

    public static function scan(): int
    {
        if (! Tenant::setting('sales.repeat', false)) {
            return 0;
        }
        $n = 0;
        foreach (self::due() as $r) {
            if (Deal::where('contact_id', $r['contact']->id)->where('is_repeat', true)->where('created_at', '>', now()->subDays(30))->exists()) {
                continue;
            }
            Deals::create(['title' => 'Beli lagi: '.$r['product'], 'value' => $r['value'], 'contact_id' => $r['contact']->id, 'owner_id' => $r['contact']->owner_id, 'is_repeat' => true, 'source' => 'repeat', 'expected_close_at' => $r['due']]);
            $n++;
        }

        return $n;
    }
}
