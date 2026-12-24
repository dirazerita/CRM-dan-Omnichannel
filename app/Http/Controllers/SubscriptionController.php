<?php

namespace App\Http\Controllers;

use App\Models\Contact;
use App\Models\Product;
use App\Models\Subscription;
use App\Services\AutoCharge;
use App\Services\Subscriptions;
use App\Support\Audit;
use Illuminate\Http\Request;

class SubscriptionController extends Controller
{
    public function index(Request $r)
    {
        $view = in_array($r->query('view'), ['active', 'paused', 'ended'], true) ? $r->query('view') : 'active';

        return view('subscriptions.index', ['view' => $view, 's' => Subscriptions::stats(), 'counts' => Subscription::selectRaw('status, count(*) n')->groupBy('status')->pluck('n', 'status'),
            'rows' => Subscription::where('status', $view)->with(['contact', 'orders' => fn ($q) => $q->latest('id')])->orderBy('next_on')->latest('id')->paginate(40)->withQueryString(),
            'contacts' => Contact::where('is_group', false)->orderBy('name')->limit(1000)->pluck('name', 'id'), 'products' => Product::where('is_active', true)->whereDoesntHave('variants')->orderBy('name')->get(['id', 'name', 'price'])]);
    }

    public function store(Request $r)
    {
        $d = $r->validate(['contact_id' => ['required', $this->own('contacts')], 'name' => 'required|string|max:120', 'unit' => 'required|in:week,month,year', 'every' => 'required|integer|between:1,24', 'starts_on' => 'required|date|after_or_equal:'.now(tz())->toDateString(), 'ends_on' => 'nullable|date|after:starts_on', 'note' => 'nullable|string|max:500',
            'items' => 'required|array|min:1|max:50', 'items.*.product_id' => ['nullable', $this->own('products')], 'items.*.name' => 'required|string|max:190', 'items.*.qty' => 'required|numeric|min:0.01', 'items.*.price' => 'required|numeric|min:0', 'items.*.discount' => 'nullable|numeric|between:0,100'],
            ['starts_on.after_or_equal' => 'Tanggal mulai paling cepat hari ini.', 'items.*.name.required' => 'Isi nama barang atau jasanya.']);
        $items = array_values(array_map(fn ($i) => ['product_id' => $i['product_id'] ?? null, 'name' => $i['name'], 'qty' => (float) $i['qty'], 'price' => round($i['price'] * (1 - ($i['discount'] ?? 0) / 100), 2)], $d['items']));
        $s = Subscription::create(['items' => $items, 'amount' => Subscriptions::total($items), 'next_on' => $d['starts_on']] + $d);
        Audit::log('tambah', $s, 'Membuat langganan '.$s->name);

        return $this->done('Langganan dibuat. Tagihan pertama terbit '.waktu($s->next_on->copy()->setTime(5, 0), 'j F Y'));
    }

    public function act(Request $r, Subscription $subscription)
    {
        $s = $subscription;
        $do = $r->validate(['do' => 'required|in:pause,resume,end,now,card'])['do'];
        Audit::log('ubah', $s, ['pause' => 'Menjeda', 'resume' => 'Melanjutkan', 'end' => 'Mengakhiri', 'now' => 'Menagih sekarang', 'card' => 'Menghentikan debit otomatis'][$do].' langganan '.$s->name);
        switch ($do) {
            case 'pause':
                abort_unless($s->status === 'active', 422);
                $s->update(['status' => 'paused']);

                return $this->done('Langganan dijeda');
            case 'resume':
                abort_unless($s->status === 'paused', 422);
                // Periode yang terlewat selama dijeda tidak ditagih.
                $n = $s->cycles;
                while (($at = Subscriptions::dateOf($s, $n))->lt(now(tz())->startOfDay()) && $n < 5000) {
                    $n++;
                }
                $s->update(['status' => 'active', 'cycles' => $n, 'next_on' => $at]);

                return $this->done('Langganan dilanjutkan. Tagihan berikutnya '.waktu($at->copy()->setTime(5, 0), 'j F Y'));
            case 'card':
                AutoCharge::forget($s);

                return $this->done('Debit otomatis dihentikan. Tagihan berikutnya dikirim sebagai tautan.');
            case 'end':
                $s->update(['status' => 'ended', 'next_on' => null]);
                AutoCharge::forget($s);

                return $this->done('Langganan diakhiri. Tagihan yang sudah terbit tetap berlaku.');
            default:
                abort_unless($s->status === 'active' && $s->next_on, 422, 'Langganan ini tidak aktif.');
                $o = Subscriptions::bill($s);

                return $o ? redirect()->route('orders.show', $o)->with('ok', 'Tagihan periode ini dibuat') : back()->with('gagal', 'Tagihan tidak bisa dibuat.');
        }
    }
}
