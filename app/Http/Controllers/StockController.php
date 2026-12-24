<?php

namespace App\Http\Controllers;

use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\StockLevel;
use App\Models\StockMove;
use App\Models\Warehouse;
use App\Services\Stock;
use Illuminate\Http\Request;

class StockController extends Controller
{
    public function index(Request $r)
    {
        $rows = Product::with('variants')->whereNotNull('stock')->when($r->query('q'), fn ($q, $v) => $q->where(fn ($w) => $w->where('name', 'like', "%{$v}%")->orWhere('sku', 'like', "%{$v}%")->orWhereHas('variants', fn ($x) => $x->where('sku', 'like', "%{$v}%"))))->orderBy('name')->paginate(30)->withQueryString();
        $lines = $rows->getCollection()->flatMap(fn ($p) => ($a = $p->variants->where('is_active', true))->isEmpty() ? [['p' => $p, 'v' => null]] : $a->map(fn ($v) => ['p' => $p, 'v' => $v]));

        return view('products.stock', ['rows' => $rows, 'lines' => $lines, 'houses' => Warehouse::orderByDesc('is_main')->orderBy('id')->get(), 'levels' => StockLevel::whereIn('product_id', $rows->pluck('id'))->get()->keyBy(fn ($l) => $l->warehouse_id.':'.$l->product_id.':'.$l->variant_id),
            'moves' => StockMove::with('product', 'variant', 'warehouse', 'user', 'order')->latest('id')->limit(40)->get()]);
    }

    public function warehouse(Request $r, ?Warehouse $warehouse = null)
    {
        $d = $r->validate(['name' => 'required|string|max:100', 'city' => 'nullable|string|max:100', 'address' => 'nullable|string|max:1000', 'phone' => 'nullable|string|max:30', 'is_main' => 'boolean', 'is_active' => 'boolean']);
        $first = ! Warehouse::exists();
        $w = $warehouse?->exists ? $warehouse : new Warehouse;
        abort_if($w->exists && ! ($d['is_active'] ?? true) && StockLevel::where('warehouse_id', $w->id)->where('qty', '!=', 0)->exists(), 422, 'Pindahkan stok di gudang ini dulu sebelum mematikannya.');
        $w->fill($d + ['is_active' => true]);
        $w->is_main = $first || $w->is_main;
        $w->save();
        if ($w->is_main) {
            Warehouse::where('id', '!=', $w->id)->update(['is_main' => false]);
        }
        if ($first) {
            Stock::adopt($w);
        }

        return $this->done($first ? 'Gudang dibuat. Semua stok yang ada dicatat di sini.' : 'Gudang disimpan');
    }

    /** @return array{0:Product,1:?ProductVariant} */
    private function goods(string $key): array
    {
        [$p, $v] = array_pad(explode('-', $key, 2), 2, 0);
        $p = Product::findOrFail((int) $p);

        return [$p, $v ? $p->variants()->findOrFail((int) $v) : null];
    }

    public function adjust(Request $r)
    {
        $d = $r->validate(['item' => 'required|string|max:40', 'warehouse_id' => ['nullable', $this->own('warehouses')], 'mode' => 'required|in:masuk,jadi', 'qty' => 'required|integer|min:0|max:10000000', 'note' => 'nullable|string|max:190'], attributes: ['qty' => 'jumlah']);
        [$p, $v] = $this->goods($d['item']);
        $w = $d['warehouse_id'] ?? null;
        $d['mode'] === 'masuk' ? Stock::move($p, $v, (int) $d['qty'], 'in', $w, null, $d['note'] ?? null) : Stock::set($p, $v, (int) $d['qty'], $w ? (int) $w : null, ($d['note'] ?? null) ?: 'Hasil hitung ulang');

        return $this->done('Stok diperbarui');
    }

    public function transfer(Request $r)
    {
        $d = $r->validate(['item' => 'required|string|max:40', 'from' => ['required', $this->own('warehouses')], 'to' => ['required', 'different:from', $this->own('warehouses')], 'qty' => 'required|integer|min:1'], ['to.different' => 'Gudang asal dan tujuan harus berbeda.'], ['from' => 'gudang asal', 'to' => 'gudang tujuan', 'qty' => 'jumlah']);
        [$p, $v] = $this->goods($d['item']);
        Stock::transfer($p, $v, (int) $d['from'], (int) $d['to'], (int) $d['qty']);

        return $this->done('Stok dipindahkan');
    }
}
