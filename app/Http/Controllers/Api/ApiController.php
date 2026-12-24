<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Channel;
use App\Models\Contact;
use App\Models\Conversation;
use App\Models\Deal;
use App\Models\Order;
use App\Models\Product;
use App\Models\Ticket;
use App\Omni\Outbound;
use App\Services\ApiShape;
use App\Services\Conversations;
use App\Services\Deals;
use App\Services\EventBus;
use App\Services\Orders;
use App\Services\Tickets;
use App\Support\Phone;
use App\Support\Tenant;
use Illuminate\Http\Request;

class ApiController extends Controller
{
    private function need(string $permission): void
    {
        abort_unless(izin($permission), 403, 'Pemilik token tidak punya izin '.$permission.'.');
    }

    private function page($q, Request $r)
    {
        $p = $q->when($r->query('updated_since'), fn ($x, $v) => $x->where('updated_at', '>=', \Carbon\Carbon::parse($v)))->latest('id')->paginate(min(100, max(1, $r->integer('per_page', 25))));

        return ['data' => collect($p->items())->map(fn ($m) => ApiShape::of($m)), 'page' => $p->currentPage(), 'last_page' => $p->lastPage(), 'total' => $p->total()];
    }

    public function me(Request $r)
    {
        $ws = Tenant::get();

        return ['workspace' => ['id' => $ws->id, 'name' => $ws->name, 'timezone' => $ws->timezone, 'demo' => $ws->is_demo], 'user' => $r->user()->only('id', 'name'), 'can_write' => $r->attributes->get('can_write')];
    }

    public function contacts(Request $r)
    {
        $this->need('contacts.view');

        return $this->page(Contact::with('tags')->search($r->query('q'))->when($r->query('phone'), fn ($q, $v) => $q->where('phone', Phone::normalize($v)))->when($r->query('tag'), fn ($q, $v) => $q->whereHas('tags', fn ($t) => $t->where('name', $v))), $r);
    }

    public function contact(Contact $contact)
    {
        $this->need('contacts.view');

        return ['data' => ApiShape::of($contact)];
    }

    private function contactData(Request $r, bool $new): array
    {
        return $r->validate(['name' => ($new ? 'required' : 'sometimes').'|string|max:150', 'phone' => 'nullable|string|max:30', 'email' => 'nullable|email|max:190', 'city' => 'nullable|string|max:100', 'address' => 'nullable|string|max:1000', 'job_title' => 'nullable|string|max:100', 'source' => 'nullable|string|max:60', 'birthday' => 'nullable|date', 'custom' => 'nullable|array', 'tags' => 'nullable|array', 'tags.*' => 'string|max:60']);
    }

    /** Nomor atau email yang sudah ada memperbarui kontak lama, bukan membuat kembar. */
    public function storeContact(Request $r)
    {
        $this->need('contacts.edit');
        $d = $this->contactData($r, true);
        $phone = Phone::normalize($d['phone'] ?? null);
        $c = ($phone ? Contact::where('phone', $phone)->first() : null) ?? (! empty($d['email']) ? Contact::where('email', mb_strtolower($d['email']))->first() : null);
        $new = ! $c;
        $c ??= new Contact(['source' => 'api']);
        $c->fill(collect($d)->except('tags', 'custom')->filter(fn ($v) => $v !== null)->all());
        $c->custom = array_merge($c->custom ?? [], $d['custom'] ?? []) ?: null;
        $c->save();
        foreach ($d['tags'] ?? [] as $t) {
            $c->addTag($t);
        }
        if ($new) {
            EventBus::fire('contact.created', ['contact' => $c->fresh()]);
        }

        return response()->json(['data' => ApiShape::of($c->fresh('tags')), 'created' => $new], $new ? 201 : 200);
    }

    public function updateContact(Request $r, Contact $contact)
    {
        $this->need('contacts.edit');
        $d = $this->contactData($r, false);
        $contact->fill(collect($d)->except('tags', 'custom')->all());
        $contact->custom = array_merge($contact->custom ?? [], $d['custom'] ?? []) ?: null;
        $contact->save();
        if (isset($d['tags'])) {
            $contact->syncTagNames($d['tags']);
        }

        return ['data' => ApiShape::of($contact->fresh('tags'))];
    }

    public function channels()
    {
        $this->need('inbox.view');

        return ['data' => Channel::orderBy('id')->get()->map(fn ($c) => $c->only('id', 'type', 'name', 'is_demo', 'is_active', 'status'))];
    }

    public function conversations(Request $r)
    {
        $this->need('inbox.view');

        return $this->page(Conversation::visibleTo($r->user())->with('contact', 'channel')->when($r->query('status'), fn ($q, $v) => $q->where('status', $v))->when($r->query('contact_id'), fn ($q, $v) => $q->where('contact_id', $v)), $r);
    }

    private function conv(Request $r, int $id): Conversation
    {
        $this->need('inbox.view');

        return Conversation::visibleTo($r->user())->with('contact', 'channel')->findOrFail($id);
    }

    public function messages(Request $r, int $conversation)
    {
        return $this->page($this->conv($r, $conversation)->messages()->getQuery(), $r);
    }

    public function reply(Request $r, int $conversation)
    {
        $c = $this->conv($r, $conversation);
        $d = $r->validate(['body' => 'required|string|max:5000', 'note' => 'boolean']);
        if ($d['note'] ?? false) {
            $m = $c->messages()->create(['channel_id' => $c->channel_id, 'direction' => 'note', 'sender_type' => 'user', 'user_id' => $r->user()->id, 'body' => $d['body'], 'status' => 'sent']);
        } else {
            $m = Outbound::send($c, ['body' => $d['body']], ['user_id' => $r->user()->id]);
        }

        return response()->json(['data' => ApiShape::of($m)], 201);
    }

    public function resolve(Request $r, int $conversation)
    {
        Conversations::resolve($this->conv($r, $conversation));

        return ['message' => 'Percakapan selesai'];
    }

    /** Kirim pesan ke nomor atau email, dengan template bila kanalnya mewajibkan. */
    public function send(Request $r)
    {
        $this->need('inbox.view');
        $d = $r->validate(['channel_id' => ['required', $this->own('channels')], 'to' => 'required|string|max:190', 'name' => 'nullable|string|max:150', 'body' => 'required_without:template|nullable|string|max:5000', 'template' => 'nullable|string|max:190', 'vars' => 'nullable|array']);
        $ch = Channel::findOrFail($d['channel_id']);
        $mail = str_contains($d['to'], '@');
        $to = $mail ? mb_strtolower($d['to']) : Phone::normalize($d['to']);
        abort_unless($to, 422, 'Nomor tujuan tidak benar.');
        $k = Contact::where($mail ? 'email' : 'phone', $to)->first() ?? Contact::create(['name' => $d['name'] ?? $d['to'], $mail ? 'email' : 'phone' => $to, 'source' => 'api']);
        $c = Outbound::conversationFor($k, $ch);
        abort_unless($c, 422, 'Kontak ini tidak punya alamat di kanal itu.');
        $data = ['body' => $d['body'] ?? ''];
        if (! empty($d['template'])) {
            $t = \App\Models\MessageTemplate::where('channel_id', $ch->id)->where('name', $d['template'])->where('status', 'APPROVED')->firstOrFail();
            $vars = array_map('strval', array_values($d['vars'] ?? []));
            $data = ['body' => $t->render($vars), 'payload' => ['template' => ['name' => $t->name, 'language' => $t->language, 'vars' => $vars]]];
        }

        return response()->json(['data' => ApiShape::of(Outbound::send($c, $data, ['user_id' => $r->user()->id])), 'conversation_id' => $c->id], 201);
    }

    public function deals(Request $r)
    {
        $this->need('deals.view');

        return $this->page(Deal::with('stage', 'contact')->when(! izin('deals.all'), fn ($q) => $q->where('owner_id', $r->user()->id))->when($r->query('status'), fn ($q, $v) => $q->where('status', $v)), $r);
    }

    public function storeDeal(Request $r)
    {
        $this->need('deals.edit');
        $d = $r->validate(['title' => 'required|string|max:190', 'value' => 'nullable|numeric|min:0', 'contact_id' => ['nullable', $this->own('contacts')], 'stage_id' => ['nullable', $this->own('stages')], 'owner_id' => ['nullable', $this->member()], 'source' => 'nullable|string|max:60', 'expected_close_at' => 'nullable|date']);

        return response()->json(['data' => ApiShape::of(Deals::create(array_filter($d, fn ($v) => $v !== null)))], 201);
    }

    public function updateDeal(Request $r, Deal $deal)
    {
        $this->need('deals.edit');
        abort_unless(izin('deals.all') || $deal->owner_id === $r->user()->id, 403);
        $d = $r->validate(['title' => 'sometimes|string|max:190', 'value' => 'sometimes|numeric|min:0', 'stage_id' => ['sometimes', $this->own('stages')], 'status' => 'sometimes|in:won,lost', 'lost_reason' => 'nullable|string|max:190', 'expected_close_at' => 'nullable|date']);
        $deal->update(collect($d)->except('stage_id', 'status', 'lost_reason')->all());
        if (isset($d['stage_id'])) {
            Deals::move($deal, (int) $d['stage_id']);
        }
        if (isset($d['status'])) {
            Deals::close($deal, $d['status'] === 'won', $d['lost_reason'] ?? null);
        }

        return ['data' => ApiShape::of($deal->fresh('stage'))];
    }

    public function tickets(Request $r)
    {
        $this->need('tickets.view');

        return $this->page(Ticket::with('contact')->when($r->query('status'), fn ($q, $v) => $q->where('status', $v)), $r);
    }

    public function storeTicket(Request $r)
    {
        $this->need('tickets.view');
        $d = $r->validate(['subject' => 'required|string|max:190', 'description' => 'nullable|string|max:10000', 'category' => 'nullable|string|max:100', 'priority' => 'nullable|in:low,normal,high,urgent', 'contact_id' => ['nullable', $this->own('contacts')]]);

        return response()->json(['data' => ApiShape::of(Tickets::create(array_filter($d) + ['source' => 'api']))], 201);
    }

    public function products(Request $r)
    {
        $this->need('commerce.view');

        return $this->page(Product::query()->when($r->query('q'), fn ($q, $v) => $q->where('name', 'like', "%{$v}%"))->when($r->query('sku'), fn ($q, $v) => $q->where('sku', $v)), $r);
    }

    /** SKU yang sama memperbarui produk, cocok untuk sinkron stok dari POS atau ERP. */
    public function storeProduct(Request $r)
    {
        $this->need('commerce.edit');
        $d = $r->validate(['sku' => 'required|string|max:100', 'name' => 'required|string|max:190', 'price' => 'required|numeric|min:0', 'stock' => 'nullable|integer|min:0', 'category' => 'nullable|string|max:100', 'description' => 'nullable|string|max:5000', 'weight' => 'nullable|integer|min:0', 'cost' => 'nullable|numeric|min:0', 'is_active' => 'boolean']);
        $p = Product::updateOrCreate(['sku' => $d['sku']], $d);

        return response()->json(['data' => ApiShape::of($p->fresh())], $p->wasRecentlyCreated ? 201 : 200);
    }

    public function orders(Request $r)
    {
        $this->need('commerce.view');

        return $this->page(Order::with('items', 'contact')->when($r->query('status'), fn ($q, $v) => $q->where('status', $v))->when($r->query('payment_status'), fn ($q, $v) => $q->where('payment_status', $v)), $r);
    }

    public function storeOrder(Request $r)
    {
        $this->need('commerce.edit');
        $d = $r->validate(['contact_id' => ['nullable', $this->own('contacts')], 'items' => 'required|array|min:1|max:100', 'items.*.sku' => 'required|string', 'items.*.qty' => 'required|numeric|min:1', 'shipping_cost' => 'nullable|numeric|min:0', 'ship_name' => 'nullable|string|max:150', 'ship_phone' => 'nullable|string|max:30', 'ship_address' => 'nullable|string|max:1000', 'ship_city' => 'nullable|string|max:100', 'note' => 'nullable|string|max:1000', 'source' => 'nullable|string|max:40']);
        $items = collect($d['items'])->map(function ($i) {
            $p = Product::where('sku', $i['sku'])->first();
            abort_unless($p, 422, 'SKU '.$i['sku'].' tidak ditemukan.');

            return ['product_id' => $p->id, 'qty' => $i['qty']];
        })->all();
        $o = Orders::create(isset($d['contact_id']) ? Contact::find($d['contact_id']) : null, $items, collect($d)->except('items', 'contact_id')->filter()->all() + ['source' => 'api']);

        return response()->json(['data' => ApiShape::of($o)], 201);
    }
}
