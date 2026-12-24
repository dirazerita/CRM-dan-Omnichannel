<?php

namespace App\Http\Controllers;

use App\Models\Channel;
use App\Models\Order;
use App\Models\Product;
use App\Models\ProductLink;
use App\Services\Marketplace;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class MarketController extends Controller
{
    public function index(Request $r)
    {
        $channels = Channel::whereIn('type', Marketplace::TYPES)->orderBy('id')->get();
        $c = $channels->firstWhere('id', $r->integer('kanal')) ?? $channels->first();

        return view('products.market', ['channels' => $channels, 'c' => $c, 'links' => $c ? ProductLink::with('product', 'variant')->where('channel_id', $c->id)->when($r->query('pasangan') === 'belum', fn ($q) => $q->whereNull('product_id'))->orderByRaw('product_id is not null')->orderBy('name')->paginate(50)->withQueryString() : null,
            'goods' => Product::with('variants')->orderBy('name')->limit(2000)->get()->flatMap(fn ($p) => ($a = $p->variants->where('is_active', true))->isEmpty() ? [$p->id.'-0' => $p->name] : $a->mapWithKeys(fn ($v) => [$p->id.'-'.$v->id => $p->name.' - '.$v->name])), 'orders' => $c ? Order::where('channel_id', $c->id)->count() : 0]);
    }

    public function act(Request $r, Channel $channel)
    {
        abort_unless(in_array($channel->type, Marketplace::TYPES, true), 404);
        $d = $r->validate(['type' => 'required|in:atur,pesanan,barang,stok,contoh', 'orders' => 'boolean', 'stock' => 'boolean']);
        try {
            $note = match ($d['type']) {
                'atur' => tap('Pengaturan disimpan', fn () => $channel->update(['settings' => array_merge($channel->settings ?? [], ['sync_orders' => $r->boolean('orders'), 'sync_stock' => $r->boolean('stock')])])),
                'pesanan' => Marketplace::pull($channel).' pesanan diperiksa',
                'barang' => vsprintf('%d barang diambil, %d sudah berpasangan', Marketplace::listings($channel)),
                'stok' => Marketplace::push($channel).' stok dikirim',
                'contoh' => 'Pesanan contoh '.Marketplace::sample($channel)->number.' dibuat',
            };
        } catch (\Symfony\Component\HttpKernel\Exception\HttpException $e) {
            throw $e;
        } catch (\Throwable $e) {
            report($e);

            return back()->with('gagal', Str::limit($e->getMessage(), 250));
        }

        return $this->done($note);
    }

    public function link(Request $r, ProductLink $link)
    {
        [$p, $v] = array_pad(explode('-', (string) $r->input('item'), 2), 2, 0);
        $p = (int) $p ? Product::findOrFail((int) $p) : null;
        $link->update(['product_id' => $p?->id, 'variant_id' => $p && (int) $v ? $p->variants()->findOrFail((int) $v)->id : null, 'error' => null]);

        return $this->done($p ? 'Barang dipasangkan' : 'Pasangan dilepas');
    }
}
