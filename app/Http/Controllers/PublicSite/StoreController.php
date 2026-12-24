<?php

namespace App\Http\Controllers\PublicSite;

use App\Models\Order;
use App\Models\Payment;
use App\Models\Product;
use App\Omni\Media;
use App\Services\Notifier;
use App\Services\Orders;
use App\Services\AutoCharge;
use App\Services\Payments;
use App\Services\Shipping;
use App\Services\Visitors;
use App\Support\Phone;
use App\Support\Tenant;
use Illuminate\Http\Request;

class StoreController extends PublicController
{
    private function open(string $slug)
    {
        $w = $this->shop($slug);
        abort_unless(Tenant::setting('store.on', true), 404);

        return $w;
    }

    public function index(Request $r, string $slug)
    {
        $w = $this->open($slug);
        $products = Product::where('is_active', true)->with('variants')->orderBy('category')->orderBy('name')->limit(500)->get()->map(fn ($p) => ['id' => $p->id, 'name' => $p->name, 'category' => $p->category, 'desc' => $p->description, 'price' => $p->price, 'compare' => $p->compare_price, 'stock' => $p->stock, 'weight' => $p->weight, 'image' => $p->imageUrl(), 'variants' => $p->variants->where('is_active', true)->map(fn ($v) => ['id' => $v->id, 'name' => $v->name, 'price' => $v->price, 'stock' => $v->stock, 'weight' => $v->weight])->values()]);

        return view('public.store', ['ws' => $w, 'products' => $products, 'cats' => $products->pluck('category')->filter()->unique()->values(), 'live' => Shipping::live(), 'add' => $r->integer('tambah') ?: null]);
    }

    public function destinations(Request $r, string $slug)
    {
        $this->open($slug);

        return response()->json(Shipping::destinations((string) $r->query('q')));
    }

    public function rates(Request $r, string $slug)
    {
        $this->open($slug);
        $d = $r->validate(['destination' => 'nullable|string|max:20', 'weight' => 'required|integer|min:0|max:500000']);

        return response()->json($this->quote($d['destination'] ?? null, (int) $d['weight']));
    }

    private function quote(?string $dest, int $weight): array
    {
        try {
            return Shipping::rates($dest, $weight);
        } catch (\Throwable $e) {
            report($e);
            abort(422, 'Ongkir belum bisa dihitung. Coba lagi sebentar.');
        }
    }

    public function checkout(Request $r, string $slug)
    {
        $this->open($slug);
        $d = $r->validate(['items' => 'required|array|min:1|max:50', 'items.*' => 'integer|min:0|max:999', 'name' => 'required|string|max:120', 'phone' => 'required|string|max:30', 'email' => 'nullable|email|max:190', 'address' => 'required|string|max:1000', 'city' => 'required|string|max:120', 'destination' => 'nullable|string|max:20', 'rate' => 'nullable|string|max:120', 'voucher_code' => 'nullable|string|max:40', 'note' => 'nullable|string|max:500'], [], ['name' => 'nama', 'phone' => 'nomor HP', 'address' => 'alamat', 'city' => 'kota', 'items' => 'keranjang']);
        abort_unless(Phone::normalize($d['phone']), 422, 'Nomor HP belum benar.');
        // Kunci keranjang berbentuk "produk" atau "produk-variasi".
        $cart = collect(array_filter($d['items']))->map(function ($n, $key) {
            [$p, $v] = array_pad(explode('-', (string) $key, 2), 2, 0);
            $p = Product::where('is_active', true)->with('variants')->find((int) $p);
            $v = $p && (int) $v ? $p->variants->where('is_active', true)->firstWhere('id', (int) $v) : null;

            return $p ? ['product_id' => $p->id, 'variant_id' => $v?->id, 'qty' => (int) $n, 'weight' => (int) ($v?->weight ?? $p->weight)] : null;
        })->filter()->values();
        abort_if($cart->isEmpty(), 422, 'Keranjang masih kosong.');
        // Ongkir dihitung ulang di server; angka dari peramban tidak pernah dipercaya.
        $rates = $this->quote($d['destination'] ?? null, (int) $cart->sum(fn ($i) => $i['weight'] * $i['qty']));
        $rate = collect($rates)->first(fn ($x) => $x['courier'].'|'.$x['service'] === ($d['rate'] ?? '')) ?? (Shipping::live() ? null : $rates[0]);
        abort_unless($rate, 422, 'Pilih kurirnya dulu.');
        $c = Visitors::contact($d['name'], $d['phone'], $d['email'] ?? null, 'toko', ['address' => $d['address'], 'city' => $d['city']]);
        $o = Orders::create($c, $cart->all(), ['source' => 'toko', 'voucher_code' => $d['voucher_code'] ?? null, 'shipping_cost' => $rate['cost'], 'courier' => $rate['courier'], 'courier_service' => $rate['service'], 'ship_name' => $d['name'], 'ship_phone' => Phone::normalize($d['phone']), 'ship_address' => $d['address'], 'ship_city' => $d['city'], 'note' => $d['note'] ?? null]);
        Notifier::managers('Pesanan baru '.$o->number, $d['name'].', '.rupiah($o->total), route('orders.show', $o));

        return redirect()->route('public.invoice', $o->token);
    }

    public function invoice(string $token)
    {
        $o = $this->find(Order::class, $token);
        $o->load('items', 'payments', 'contact');

        return view('public.invoice', ['o' => $o, 'ws' => Tenant::get(), 'methods' => Payments::methods(), 'banks' => array_filter(array_map('trim', explode("\n", (string) Tenant::setting('store.bank_accounts')))), 'manual' => $o->payments->where('provider', 'manual')->whereIn('status', ['pending', 'review'])->last()]);
    }

    public function pay(Request $r, string $token)
    {
        $o = $this->find(Order::class, $token);
        abort_if($o->payment_status === 'paid', 422, 'Pesanan ini sudah lunas.');
        abort_if($o->status === 'cancelled', 422, 'Pesanan ini sudah dibatalkan.');
        $m = $r->validate(['method' => 'required|string|max:20', 'simpan' => 'boolean'])['method'];
        $s = $r->boolean('simpan') ? $o->subscription : null;
        abort_if($s && (! isset(AutoCharge::providers()[$m]) || $s->status === 'ended'), 422, 'Debit otomatis tidak tersedia untuk cara bayar ini.');
        try {
            $p = Payments::start($o, $m, null, $s?->id);
        } catch (\RuntimeException $e) {
            report($e);
            abort(422, 'Cara bayar ini sedang bermasalah. Coba cara lain atau hubungi kami.');
        }

        return $p->url ? redirect()->away($p->url) : redirect(route('public.invoice', $token).'#transfer');
    }

    public function proof(Request $r, string $token)
    {
        $o = $this->find(Order::class, $token);
        abort_if($o->payment_status === 'paid', 422, 'Pesanan ini sudah lunas.');
        $r->validate(['proof' => 'required|file|mimes:jpg,jpeg,png,webp,pdf|max:5120'], [], ['proof' => 'bukti transfer']);
        abort_unless(isset(Payments::methods()['manual']), 422, 'Transfer manual tidak tersedia.');
        $p = $o->payments()->where('provider', 'manual')->whereIn('status', ['pending', 'review'])->latest('id')->first() ?? Payments::start($o, 'manual');
        $p->update(['proof_path' => Media::upload($r->file('proof'), $o->workspace_id)['path'], 'proof_check' => null, 'status' => 'review']);
        $o->update(['payment_status' => 'review']);
        Notifier::managers('Bukti transfer '.$o->number, ($o->contact?->name ?? 'Pelanggan').', '.rupiah($p->amount), route('orders.show', $o));

        return back()->with('ok', 'Bukti sudah kami terima. Kami cek dulu, lalu pesanan diproses.');
    }

    /** Pelanggan menghentikan debit otomatis dari halaman tagihannya sendiri. */
    public function stopAuto(string $token)
    {
        $s = $this->find(Order::class, $token)->subscription;
        abort_unless($s?->auto_charge, 404);
        AutoCharge::forget($s);
        Notifier::managers('Debit otomatis '.$s->name.' dihentikan', $s->contact?->name.' menghentikannya sendiri. Tagihan berikutnya dikirim sebagai tautan.', route('subscriptions.index'));

        return back()->with('ok', 'Debit otomatis sudah dihentikan dan kartu Anda dihapus dari catatan kami.');
    }

    private function demo(string $ref): Payment
    {
        $p = $this->find(Payment::class, $ref, 'reference');
        abort_unless($p->provider === 'demo' && Tenant::get()->is_demo, 404);

        return $p;
    }

    public function demoPay(string $reference)
    {
        return view('public.demo-pay', ['p' => $this->demo($reference), 'ws' => Tenant::get()]);
    }

    public function demoPaid(string $reference)
    {
        $p = $this->demo($reference);
        AutoCharge::remember($p, 'demo', 'kartu berakhiran 4242', null);
        Payments::settle($p, 'simulasi');

        return redirect()->to($p->order ? $p->order->url() : route('public.booking.show', $p->booking->token))->with('ok', 'Pembayaran simulasi berhasil. Tidak ada uang yang berpindah.');
    }
}
