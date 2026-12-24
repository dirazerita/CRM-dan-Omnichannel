<?php

namespace App\Http\Controllers;

use App\Models\Product;
use App\Omni\Media;
use App\Support\Tenant;
use Illuminate\Http\Request;

class ProductController extends Controller
{
    public function index(Request $r)
    {
        return view('products.index', ['rows' => Product::when($r->query('q'), fn ($q, $v) => $q->where(fn ($w) => $w->where('name', 'like', "%{$v}%")->orWhere('sku', 'like', "%{$v}%")))->when($r->query('kategori'), fn ($q, $v) => $q->where('category', $v))->when($r->query('stok') === 'tipis', fn ($q) => $q->whereNotNull('stock')->where('stock', '<=', 5))->orderByDesc('is_active')->orderBy('name')->paginate(40)->withQueryString(),
            'cats' => Product::whereNotNull('category')->distinct()->orderBy('category')->pluck('category'), 'url' => route('public.store', Tenant::get()->slug)]);
    }

    public function save(Request $r, ?Product $product = null)
    {
        $d = $r->validate(['name' => 'required|string|max:190', 'sku' => 'nullable|string|max:100', 'category' => 'nullable|string|max:100', 'description' => 'nullable|string|max:5000', 'price' => 'required|numeric|min:0', 'compare_price' => 'nullable|numeric|min:0', 'cost' => 'nullable|numeric|min:0', 'stock' => 'nullable|integer|min:0', 'weight' => 'nullable|integer|min:0', 'reorder_days' => 'nullable|integer|min:1|max:730', 'retailer_id' => 'nullable|string|max:100', 'is_active' => 'boolean', 'image' => 'nullable|image|max:5120']);
        unset($d['image']);
        $d['cost'] ??= 0;
        $d['weight'] ??= 0;
        if ($r->hasFile('image')) {
            $d['image_path'] = Media::upload($r->file('image'), Tenant::id())['path'];
        }
        ($product?->exists ? $product : new Product)->fill($d)->save();

        return $this->done('Produk disimpan');
    }

    /** CSV dengan judul kolom: nama, sku, kategori, harga, stok, berat, deskripsi. */
    public function import(Request $r)
    {
        $r->validate(['file' => 'required|file|max:5120']);
        $f = fopen($r->file('file')->getRealPath(), 'r');
        $first = (string) fgets($f);
        $sep = substr_count($first, ';') > substr_count($first, ',') ? ';' : ',';
        $alias = ['nama' => 'name', 'name' => 'name', 'nama produk' => 'name', 'sku' => 'sku', 'kode' => 'sku', 'kategori' => 'category', 'category' => 'category', 'harga' => 'price', 'price' => 'price', 'stok' => 'stock', 'stock' => 'stock', 'berat' => 'weight', 'weight' => 'weight', 'deskripsi' => 'description', 'description' => 'description', 'modal' => 'cost'];
        $head = array_map(fn ($h) => $alias[mb_strtolower(trim(preg_replace('/^\xEF\xBB\xBF/', '', $h)))] ?? null, str_getcsv($first, $sep, '"', ''));
        abort_unless(in_array('name', $head, true) && in_array('price', $head, true), 422, 'Berkas harus punya kolom nama dan harga.');
        $n = 0;
        while (($row = fgetcsv($f, 0, $sep, '"', '')) !== false && $n < 5000) {
            $d = [];
            foreach ($head as $i => $k) {
                if ($k && isset($row[$i]) && trim($row[$i]) !== '') {
                    $d[$k] = trim($row[$i]);
                }
            }
            if (empty($d['name'])) {
                continue;
            }
            foreach (['price', 'cost'] as $k) {
                if (isset($d[$k])) {
                    $d[$k] = angka_dari($d[$k]);
                }
            }
            foreach (['stock', 'weight'] as $k) {
                if (isset($d[$k])) {
                    $d[$k] = max(0, (int) angka_dari($d[$k]));
                }
            }
            $p = (! empty($d['sku']) ? Product::where('sku', $d['sku'])->first() : null) ?? Product::where('name', $d['name'])->first() ?? new Product;
            $p->fill($d)->save();
            $n++;
        }
        fclose($f);

        return $this->done($n.' produk diimpor');
    }

    public function destroy(Product $product)
    {
        $product->delete();

        return $this->done('Produk dihapus');
    }
}
