<?php

namespace App\Http\Controllers;

use App\Models\Contact;
use App\Models\Deal;
use App\Models\Product;
use App\Models\Quote;
use App\Omni\Outbound;
use App\Services\Actions;
use App\Services\Notifier;
use App\Services\Orders;
use App\Services\Timelines;
use App\Support\Audit;
use App\Support\Tenant;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class QuoteController extends Controller
{
    public function index(Request $r)
    {
        return view('quotes.index', ['rows' => $this->visible($r)->with('contact', 'user', 'deal')->when($r->query('status'), fn ($q, $v) => $q->where('status', $v))->when($r->query('q'), fn ($q, $v) => $q->where(fn ($w) => $w->where('number', 'like', "%{$v}%")->orWhere('title', 'like', "%{$v}%")))->latest('id')->paginate(30)->withQueryString()]);
    }

    private function visible(Request $r)
    {
        return Quote::query()->when(! izin('deals.all'), fn ($q) => $q->where('user_id', $r->user()->id));
    }

    private function form(?Quote $q, ?Deal $deal = null)
    {
        return view('quotes.form', ['q' => $q, 'deal' => $deal, 'contacts' => Contact::orderBy('name')->limit(1000)->pluck('name', 'id'), 'products' => OrderController::goods(), 'limit' => $this->limit(),
            'rows' => ($q?->items ?? $deal?->items ?? collect())->map(fn ($i) => ['product_id' => $i->product_id ?? '', 'variant_id' => $i->variant_id ?? '', 'name' => $i->name, 'qty' => (float) $i->qty, 'price' => (float) $i->price, 'discount' => (float) $i->discount])->values()]);
    }

    private function limit(): float
    {
        return (float) Tenant::setting('sales.quote_discount_limit', 10);
    }

    public function create(Request $r)
    {
        return $this->form(null, Deal::with('items')->find($r->integer('deal')));
    }

    public function edit(Request $r, int $quote)
    {
        return $this->form($this->visible($r)->with('items', 'contact', 'deal', 'order')->findOrFail($quote));
    }

    private function fill(Request $r, Quote $q): Quote
    {
        $d = $r->validate(['title' => 'required|string|max:190', 'contact_id' => ['required', $this->own('contacts')], 'deal_id' => ['nullable', $this->own('deals')], 'intro' => 'nullable|string|max:5000', 'terms' => 'nullable|string|max:5000', 'discount' => 'nullable|numeric|min:0', 'tax_rate' => 'nullable|numeric|between:0,100', 'valid_until' => 'nullable|date', 'items' => 'required|array|min:1|max:100', 'items.*.variant_id' => 'nullable|integer', 'items.*.product_id' => ['nullable', $this->own('products')], 'items.*.name' => 'required|string|max:190', 'items.*.qty' => 'required|numeric|min:0.01', 'items.*.price' => 'required|numeric|min:0', 'items.*.discount' => 'nullable|numeric|between:0,100'], ['items.*.name.required' => 'Nama barang wajib diisi.']);
        $q->fill(collect($d)->except('items')->all());
        $q->discount = $d['discount'] ?? 0;
        $q->tax_rate = $d['tax_rate'] ?? 0;
        $q->save();
        $q->items()->delete();
        $q->items()->createMany(collect($d['items'])->map(fn ($i) => ['product_id' => $i['product_id'] ?? null, 'variant_id' => ($i['product_id'] ?? null) ? ($i['variant_id'] ?? null) : null, 'name' => $i['name'], 'qty' => $i['qty'], 'price' => $i['price'], 'discount' => $i['discount'] ?? 0])->all());
        $q->recalculate();

        return $q->fresh('items');
    }

    public function store(Request $r)
    {
        $last = (int) preg_replace('/\D/', '', (string) Quote::latest('id')->value('number'));
        $q = $this->fill($r, new Quote(['number' => 'QUO-'.str_pad((string) ($last + 1), 5, '0', STR_PAD_LEFT), 'token' => Str::random(32), 'user_id' => $r->user()->id, 'status' => 'draft']));

        return redirect()->route('quotes.edit', $q)->with('ok', 'Penawaran '.$q->number.' dibuat');
    }

    public function update(Request $r, int $quote)
    {
        $q = $this->visible($r)->findOrFail($quote);
        abort_if($q->status === 'accepted', 422, 'Penawaran yang sudah diterima tidak bisa diubah. Salin menjadi penawaran baru.');
        $sent = in_array($q->status, ['sent', 'viewed', 'rejected', 'approved', 'expired'], true);
        $this->fill($r, $q);
        if ($sent) {
            // Isi berubah setelah dikirim: jadi revisi baru dan harus dikirim ulang.
            $q->update(['status' => 'draft', 'revision' => $q->revision + 1, 'approved_by' => null]);
        }

        return $this->done('Penawaran disimpan');
    }

    /** Diskon terbesar di penawaran ini, dalam persen dari harga awal. */
    public static function discountOf(Quote $q): float
    {
        $full = $q->items->sum(fn ($i) => $i->qty * $i->price);

        return $full > 0 ? 100 * (1 - max(0, $q->subtotal - $q->discount) / $full) : 0;
    }

    public function act(Request $r, int $quote)
    {
        $q = $this->visible($r)->with('items', 'contact')->findOrFail($quote);
        switch ($r->input('type')) {
            case 'send':
                if ($q->status === 'draft' && self::discountOf($q) > $this->limit() && ! izin('quotes.approve')) {
                    $q->update(['status' => 'approval']);
                    Notifier::managers('Penawaran '.$q->number.' butuh persetujuan', 'Diskon '.angka(self::discountOf($q), 1).'% oleh '.$r->user()->name, route('quotes.edit', $q));

                    return $this->done('Diskonnya di atas batas. Penawaran dikirim ke supervisor untuk disetujui.');
                }
                abort_if($q->status === 'approval', 422, 'Masih menunggu persetujuan supervisor.');
                $q->update(['status' => 'sent', 'sent_at' => now()]);
                Timelines::add($q->contact, 'quote', 'Penawaran '.$q->number.' dikirim, '.rupiah($q->total), url: route('quotes.edit', $q), deal: $q->deal);
                $ch = $q->deal?->conversation ?? (($c = Actions::defaultChannel($q->contact)) ? Outbound::conversationFor($q->contact, $c) : null);
                if ($r->boolean('chat') && $ch) {
                    Outbound::send($ch, ['body' => 'Halo '.$q->contact->firstName().', berikut penawaran '.$q->title.' senilai '.rupiah($q->total).".\n\nLihat dan setujui di sini:\n".$q->url()], ['user_id' => $r->user()->id]);

                    return $this->done('Penawaran dikirim lewat chat');
                }

                return $this->done('Penawaran siap. Salin tautannya untuk dibagikan.');
            case 'approve':
                abort_unless(izin('quotes.approve'), 403, 'Peran Anda tidak boleh menyetujui penawaran.');
                $q->update(['status' => 'approved', 'approved_by' => $r->user()->id]);
                Notifier::send($q->user_id, 'Penawaran '.$q->number.' disetujui', 'Silakan kirim ke pelanggan.', route('quotes.edit', $q));

                return $this->done('Disetujui');
            case 'reject':
                abort_unless(izin('quotes.approve'), 403);
                $q->update(['status' => 'draft']);
                Notifier::send($q->user_id, 'Penawaran '.$q->number.' perlu diubah', mb_substr((string) $r->input('why'), 0, 190), route('quotes.edit', $q));

                return $this->done('Dikembalikan ke pembuatnya');
            case 'order':
                abort_unless($q->status === 'accepted', 422, 'Pelanggan belum menerima penawaran ini.');
                abort_if($q->order_id, 422, 'Pesanan untuk penawaran ini sudah ada.');

                return redirect()->route('orders.show', self::toOrder($q));
            case 'copy':
                $n = $q->replicate(['order_id', 'approved_by', 'sent_at', 'viewed_at', 'accepted_at', 'signed_name', 'signature', 'signed_ip']);
                $last = (int) preg_replace('/\D/', '', (string) Quote::latest('id')->value('number'));
                $n->fill(['number' => 'QUO-'.str_pad((string) ($last + 1), 5, '0', STR_PAD_LEFT), 'token' => Str::random(32), 'status' => 'draft', 'views' => 0, 'revision' => 1])->save();
                $n->items()->createMany($q->items->map(fn ($i) => $i->only('product_id', 'variant_id', 'name', 'qty', 'price', 'discount'))->all());

                return redirect()->route('quotes.edit', $n)->with('ok', 'Disalin menjadi '.$n->number);
        }
        abort(422);
    }

    public static function toOrder(Quote $q): \App\Models\Order
    {
        $o = Orders::create($q->contact, $q->items->map(fn ($i) => ['product_id' => $i->product_id, 'variant_id' => $i->variant_id, 'name' => $i->name, 'qty' => $i->qty, 'price' => $i->price * (1 - $i->discount / 100)])->all(), ['trusted' => true, 'discount' => $q->discount, 'deal_id' => $q->deal_id, 'source' => 'penawaran']);
        // Pajak mengikuti penawaran yang disetujui pelanggan, bukan pengaturan toko.
        $o->update(['tax' => $q->tax, 'total' => $q->total]);
        $q->update(['order_id' => $o->id]);

        return $o;
    }

    public function destroy(Request $r, int $quote)
    {
        $q = $this->visible($r)->findOrFail($quote);
        abort_if($q->status === 'accepted', 422, 'Penawaran yang sudah ditandatangani pelanggan tidak bisa dihapus.');
        Audit::log('hapus', $q, 'Menghapus penawaran '.$q->number);
        $q->delete();

        return redirect()->route('quotes.index')->with('ok', 'Penawaran dihapus');
    }
}
