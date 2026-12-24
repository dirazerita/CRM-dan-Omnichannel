<?php

namespace App\Http\Controllers;

use App\Ai\Assist;
use App\Models\Contact;
use App\Models\Conversation;
use App\Models\Order;
use App\Models\Payment;
use App\Models\Product;
use App\Omni\Outbound;
use App\Services\Actions;
use App\Services\Orders;
use App\Services\Payments;
use App\Support\Audit;
use App\Support\Tenant;
use Illuminate\Http\Request;

class OrderController extends Controller
{
    public function index(Request $r)
    {
        $view = $r->query('view', 'all');
        $q = Order::with('contact', 'user', 'channel')->when($r->integer('kanal'), fn ($x, $v) => $x->where('channel_id', $v))->withCount('items')->when($r->query('q'), fn ($x, $v) => $x->where(fn ($w) => $w->where('number', 'like', "%{$v}%")->orWhere('awb', 'like', "%{$v}%")->orWhere('external_id', $v)->orWhereHas('contact', fn ($c) => $c->search($v))));
        match ($view) {
            'unpaid' => $q->where('payment_status', 'unpaid')->where('status', '!=', 'cancelled'), 'review' => $q->where('payment_status', 'review'), 'pack' => $q->where('payment_status', 'paid')->whereIn('status', ['new', 'processing']),
            'shipped', 'completed', 'cancelled' => $q->where('status', $view), default => null,
        };
        $live = fn () => Order::where('status', '!=', 'cancelled');
        $month = Order::where('payment_status', 'paid')->where('paid_at', '>=', now(tz())->startOfMonth()->utc());

        return view('orders.index', ['view' => $view, 'rows' => $q->latest('id')->paginate(30)->withQueryString(), 'counts' => ['unpaid' => $live()->where('payment_status', 'unpaid')->count(), 'review' => $live()->where('payment_status', 'review')->count(), 'pack' => $live()->where('payment_status', 'paid')->whereIn('status', ['new', 'processing'])->count()], 'month' => (clone $month)->sum('total'), 'n' => (clone $month)->count(), 'due' => $live()->where('payment_status', 'unpaid')->sum('total')]);
    }

    public function create(Request $r)
    {
        $c = Conversation::find((int) $r->query('percakapan'));

        return view('orders.form', ['contact' => $c?->contact ?? Contact::find((int) $r->query('kontak')), 'conversation' => $c, 'contacts' => Contact::orderBy('name')->limit(2000)->pluck('name', 'id'), 'products' => self::goods()]);
    }

    /** Produk beserta variasinya untuk dipilih di formulir. */
    public static function goods()
    {
        return Product::where('is_active', true)->with('variants')->orderBy('name')->get()->map(fn ($p) => ['id' => $p->id, 'name' => $p->name, 'price' => $p->price, 'variants' => $p->variants->where('is_active', true)->map(fn ($v) => ['id' => $v->id, 'name' => $v->name, 'price' => $v->price])->values()]);
    }

    /** Label 100 x 150 mm, satu atau banyak pesanan sekaligus. */
    public function labels(Request $r)
    {
        $ids = array_slice(array_filter(array_map('intval', explode(',', (string) $r->query('id')))), 0, 100);
        $orders = Order::with('items.product', 'items.variant', 'contact', 'warehouse', 'channel')->whereIn('id', $ids)->get();
        abort_if($orders->isEmpty(), 404, 'Pilih pesanan yang mau dicetak.');
        Order::whereIn('id', $orders->pluck('id'))->update(['label_printed_at' => now()]);

        return view('orders.label', ['orders' => $orders]);
    }

    public function store(Request $r)
    {
        $d = $r->validate(['contact_id' => ['required', $this->own('contacts')], 'conversation_id' => ['nullable', $this->own('conversations')], 'deal_id' => ['nullable', $this->own('deals')], 'items' => 'required|array|min:1|max:100', 'items.*.product_id' => 'nullable|integer', 'items.*.variant_id' => 'nullable|integer', 'items.*.name' => 'nullable|string|max:190', 'items.*.qty' => 'required|numeric|min:0.01', 'items.*.price' => 'required|numeric|min:0', 'items.*.discount' => 'nullable|numeric|between:0,100',
            'discount' => 'nullable|numeric|min:0', 'shipping_cost' => 'nullable|numeric|min:0', 'voucher_code' => 'nullable|string|max:40', 'points_used' => 'nullable|integer|min:0', 'ship_name' => 'nullable|string|max:120', 'ship_phone' => 'nullable|string|max:32', 'ship_address' => 'nullable|string|max:1000', 'ship_city' => 'nullable|string|max:120', 'courier' => 'nullable|string|max:60', 'note' => 'nullable|string|max:1000', 'send' => 'boolean']);
        $items = array_map(fn ($i) => ['price' => $i['price'] * (1 - ($i['discount'] ?? 0) / 100)] + $i, $d['items']);
        $o = Orders::create(Contact::find($d['contact_id']), $items, ['trusted' => true, 'source' => ! empty($d['conversation_id']) ? 'chat' : 'manual'] + $d);
        $note = 'Pesanan dibuat';
        if ($r->boolean('send')) {
            $note = $this->invoice($o) ? 'Pesanan dibuat dan tagihan dikirim' : 'Pesanan dibuat. Kontak ini belum punya kanal untuk mengirim tagihan.';
        }

        return redirect()->route('orders.show', $o)->with('ok', $note);
    }

    private function invoice(Order $o): bool
    {
        $c = $o->conversation;
        if (! $c && $o->contact && ($ch = Actions::defaultChannel($o->contact))) {
            $c = Outbound::conversationFor($o->contact, $ch);
        }
        if (! $c) {
            return false;
        }
        Outbound::send($c, ['body' => "Tagihan {$o->number}\nTotal ".rupiah($o->total)."\n\nLihat rincian dan bayar di sini:\n".$o->url()], ['user_id' => auth()->id()]);

        return true;
    }

    public function show(Order $order)
    {
        $order->load('items.product', 'contact', 'conversation.channel', 'deal', 'user', 'payments');

        return view('orders.show', ['houses' => \App\Services\Stock::warehouses()->pluck('name', 'id'), 'o' => $order, 'methods' => Payments::methods()]);
    }

    public function act(Request $r, Order $order)
    {
        $d = $r->validate(['type' => 'required|in:status,ship,invoice,refund,note,warehouse', 'warehouse_id' => ['nullable', $this->own('warehouses')], 'status' => 'nullable|in:'.implode(',', array_keys(Order::STATUSES)), 'courier' => 'nullable|string|max:60', 'awb' => 'nullable|string|max:100', 'note' => 'nullable|string|max:1000']);
        switch ($d['type']) {
            case 'warehouse':
                abort_if($order->status === 'cancelled' || $order->shipped_at, 422, 'Pesanan ini sudah dikirim atau dibatalkan.');
                \App\Services\Stock::restore($order);
                $order->update(['warehouse_id' => $d['warehouse_id'] ?? null]);
                \App\Services\Stock::sell($order->fresh());

                return $this->done('Gudang pengirim diganti');
            case 'status':
                abort_unless($d['status'] ?? null, 422);
                abort_if($order->status === 'cancelled', 422, 'Pesanan yang sudah dibatalkan tidak bisa dibuka lagi. Buat pesanan baru.');
                Orders::setStatus($order, $d['status']);

                return $this->done('Status pesanan: '.Order::STATUSES[$d['status']]);
            case 'ship':
                $order->update(['courier' => $d['courier'] ?? $order->courier, 'awb' => $d['awb'] ?? null]);
                Orders::setStatus($order, 'shipped');

                return $this->done('Pesanan ditandai dikirim');
            case 'invoice':
                return $this->invoice($order) ? $this->done('Tagihan dikirim') : back()->with('gagal', 'Kontak ini belum punya kanal. Salin tautan tagihannya.');
            case 'refund':
                abort_unless(izin('payments.verify') && $order->payment_status === 'paid', 403);
                $order->update(['payment_status' => 'refunded']);
                Audit::log('ubah', $order, 'Menandai uang '.$order->number.' dikembalikan');

                return $this->done('Ditandai sudah dikembalikan. Uangnya tetap Anda kirim sendiri.');
        }
        $order->update(['note' => $d['note'] ?? null]);

        return $this->done();
    }

    public function verify(Request $r, Payment $payment)
    {
        $d = $r->validate(['ok' => 'required|boolean', 'check' => 'boolean']);
        if ($r->boolean('check')) {
            $x = Assist::checkProof($payment);
            if ($x) {
                $payment->update(['proof_check' => $x]);
            }

            return $x ? $this->done('Bukti sudah dibaca AI') : back()->with('gagal', 'Bukti ini tidak bisa dibaca AI. Pastikan kunci AI terisi dan buktinya berupa foto.');
        }
        abort_if($payment->status === 'paid', 422, 'Pembayaran ini sudah lunas.');
        if ($d['ok']) {
            Payments::settle($payment, 'transfer', $r->user()->id);
            Audit::log('ubah', $payment->order ?? $payment->booking, 'Menerima pembayaran '.$payment->reference);

            return $this->done('Pembayaran diterima');
        }
        $payment->update(['status' => 'failed', 'verified_by' => $r->user()->id]);
        $payment->order?->update(['payment_status' => 'unpaid']);

        return $this->done('Bukti ditolak, tagihan dibuka lagi');
    }
}
