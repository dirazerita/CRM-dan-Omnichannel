<?php

namespace App\Http\Controllers;

use App\Models\Attachment;
use App\Models\Contact;
use App\Models\Deal;
use App\Models\Note;
use App\Models\Pipeline;
use App\Models\Product;
use App\Models\Stage;
use App\Services\Deals;
use App\Support\Audit;
use App\Support\CustomFields;
use Illuminate\Http\Request;

class DealController extends Controller
{
    private function visible(Request $r)
    {
        return Deal::query()->when(! izin('deals.all'), fn ($q) => $q->where('owner_id', $r->user()->id));
    }

    private function guard(Request $r, Deal $d): Deal
    {
        abort_unless(izin('deals.all') || $d->owner_id === $r->user()->id, 403, 'Deal ini milik orang lain.');

        return $d;
    }

    public function index(Request $r)
    {
        $pipes = Pipeline::with('stages')->orderBy('position')->orderBy('id')->get();
        $pipe = $pipes->firstWhere('id', $r->integer('pipeline')) ?? $pipes->first();
        $q = $this->visible($r)->where('pipeline_id', $pipe?->id)->with('contact', 'company', 'owner', 'stage', 'tags')->when($r->query('q'), fn ($x, $v) => $x->where(fn ($w) => $w->where('title', 'like', "%{$v}%")->orWhereHas('contact', fn ($c) => $c->search($v))))->when($r->query('owner'), fn ($x, $v) => $x->where('owner_id', $v));
        $list = $r->query('view') === 'daftar';
        $deals = $list
            ? $q->when($r->query('status'), fn ($x, $v) => $x->where('status', $v))->orderByRaw("case status when 'open' then 0 else 1 end")->orderBy('expected_close_at')->latest('id')->paginate(40)->withQueryString()
            : $q->where('status', 'open')->orderBy('position')->latest('id')->limit(500)->get()->when($r->boolean('rotting'), fn ($c) => $c->filter->isRotting());

        return view('deals.index', ['pipes' => $pipes, 'pipe' => $pipe, 'deals' => $deals, 'list' => $list, 'people' => $this->people(), 'contacts' => Contact::orderBy('name')->limit(1000)->pluck('name', 'id'), 'fields' => CustomFields::of('deal'),
            'closed' => $list ? null : $this->visible($r)->where('pipeline_id', $pipe?->id)->where('closed_at', '>=', now(tz())->startOfMonth()->utc())->get(['status', 'value'])]);
    }

    private function data(Request $r, ?Deal $d = null): array
    {
        $v = $r->validate(['title' => ($d ? 'sometimes|' : '').'required|string|max:190', 'value' => 'nullable|numeric|min:0|max:99999999999999', 'contact_id' => ['nullable', $this->own('contacts')], 'company_id' => ['nullable', $this->own('companies')], 'stage_id' => ['nullable', $this->own('stages')], 'owner_id' => ['nullable', $this->member()], 'source' => 'nullable|string|max:60', 'priority' => 'nullable|in:low,normal,high,urgent', 'expected_close_at' => 'nullable|date', 'description' => 'nullable|string|max:5000', 'custom' => 'nullable|array']);
        $v['custom'] = CustomFields::read('deal', $v['custom'] ?? null, $d?->custom);
        if (array_key_exists('value', $v)) {
            $v['value'] ??= 0;
        }
        if (! izin('deals.all')) {
            $v['owner_id'] = $r->user()->id;
        }

        return $v;
    }

    public function store(Request $r)
    {
        $v = $this->data($r);
        if (! empty($v['contact_id']) && empty($v['company_id'])) {
            $v['company_id'] = Contact::find($v['contact_id'])->company_id;
        }
        $d = Deals::create(array_filter($v, fn ($x) => $x !== null));

        return redirect()->route('deals.show', $d)->with('ok', 'Deal ditambahkan');
    }

    public function show(Request $r, Deal $deal)
    {
        $this->guard($r, $deal)->load('pipeline.stages', 'stage', 'contact.company', 'company', 'owner', 'items.product', 'quotes', 'splits.user', 'history.from', 'history.to', 'history.user', 'conversation.channel');

        return view('deals.show', ['d' => $deal, 'chance' => Deals::winChance($deal), 'why' => \App\Services\WinModel::explain($deal), 'notes' => Note::where('notable_type', 'deal')->where('notable_id', $deal->id)->with('user')->orderByDesc('is_pinned')->latest('id')->get(), 'files' => Attachment::where('attachable_type', 'deal')->where('attachable_id', $deal->id)->with('user')->latest('id')->get(),
            'timeline' => $deal->timeline()->with('user')->latest('id')->limit(40)->get(), 'tasks' => $deal->tasks()->orderByRaw('done_at is not null')->orderBy('due_at')->get(), 'people' => $this->people(), 'fields' => CustomFields::of('deal'), 'products' => Product::where('is_active', true)->orderBy('name')->get(['id', 'name', 'price']), 'reasons' => Deals::lostReasons(), 'contacts' => Contact::orderBy('name')->limit(1000)->pluck('name', 'id')]);
    }

    public function update(Request $r, Deal $deal)
    {
        $v = $this->data($r, $this->guard($r, $deal));
        $deal->update(collect($v)->except('stage_id')->all());
        if (! empty($v['stage_id'])) {
            Deals::move($deal, (int) $v['stage_id']);
        }

        return $this->done('Deal disimpan');
    }

    public function move(Request $r, Deal $deal)
    {
        $d = $r->validate(['stage_id' => ['required', $this->own('stages')], 'position' => 'nullable|integer|min:0']);
        Deals::move($this->guard($r, $deal), (int) $d['stage_id']);
        if (isset($d['position'])) {
            $ids = Deal::where('stage_id', $d['stage_id'])->where('status', 'open')->where('id', '!=', $deal->id)->orderBy('position')->latest('id')->pluck('id')->all();
            array_splice($ids, $d['position'], 0, [$deal->id]);
            foreach ($ids as $i => $id) {
                Deal::where('id', $id)->update(['position' => $i]);
            }
        }

        return $this->done('Deal dipindahkan');
    }

    public function close(Request $r, Deal $deal)
    {
        $d = $r->validate(['result' => 'required|in:won,lost,open', 'reason' => 'required_if:result,lost|nullable|string|max:190'], ['reason.required_if' => 'Pilih alasan kalah.']);
        $this->guard($r, $deal);
        $d['result'] === 'open' ? $deal->update(['status' => 'open', 'closed_at' => null, 'lost_reason' => null]) : Deals::close($deal, $d['result'] === 'won', $d['reason'] ?? null);

        return $this->done(['won' => 'Selamat, deal ini menang', 'lost' => 'Deal ditandai kalah', 'open' => 'Deal dibuka lagi'][$d['result']]);
    }

    public function items(Request $r, Deal $deal)
    {
        $this->guard($r, $deal);
        $d = $r->validate(['items' => 'nullable|array|max:100', 'items.*.product_id' => ['nullable', $this->own('products')], 'items.*.name' => 'nullable|string|max:190', 'items.*.qty' => 'required|numeric|min:0.01', 'items.*.price' => 'required|numeric|min:0', 'items.*.discount' => 'nullable|numeric|between:0,100']);
        $rows = collect($d['items'] ?? [])->filter(fn ($i) => trim((string) ($i['name'] ?? '')) !== '')->map(fn ($i) => ['product_id' => $i['product_id'] ?: null, 'name' => $i['name'], 'qty' => $i['qty'], 'price' => $i['price'], 'discount' => $i['discount'] ?? 0]);
        $deal->items()->delete();
        $deal->items()->createMany($rows->all());
        if ($rows->isNotEmpty()) {
            $deal->update(['value' => $rows->sum(fn ($i) => $i['qty'] * $i['price'] * (1 - $i['discount'] / 100))]);
        }

        return $this->done('Produk disimpan, nilai deal dihitung ulang');
    }

    public function splits(Request $r, Deal $deal)
    {
        $this->guard($r, $deal);
        abort_unless(izin('deals.all'), 403, 'Pembagian kredit diatur oleh supervisor.');
        $d = $r->validate(['splits' => 'nullable|array|max:20', 'splits.*.user_id' => ['nullable', $this->member()], 'splits.*.percent' => 'nullable|numeric|between:0,100']);
        Deals::split($deal, $d['splits'] ?? []);
        Audit::log('ubah', $deal, 'Mengubah pembagian kredit '.$deal->title);

        return $this->done('Pembagian kredit disimpan');
    }

    public function destroy(Request $r, Deal $deal)
    {
        Audit::log('deal.delete', $this->guard($r, $deal), 'Menghapus deal '.$deal->title);
        $deal->delete();

        return redirect()->route('deals.index')->with('ok', 'Deal dihapus');
    }

    public function pipelines()
    {
        return view('deals.pipelines', ['pipes' => Pipeline::with(['stages' => fn ($q) => $q->withCount('deals')])->withCount('deals')->orderBy('position')->get(), 'req' => Deals::REQUIRABLE]);
    }

    public function savePipeline(Request $r)
    {
        $d = $r->validate(['id' => 'nullable|integer', 'name' => 'required|string|max:100', 'stages' => 'required|array|min:1|max:20', 'stages.*.id' => 'nullable|integer', 'stages.*.name' => 'required|string|max:60', 'stages.*.probability' => 'required|integer|between:0,100', 'stages.*.rot_days' => 'nullable|integer|min:0', 'stages.*.color' => ['required', 'regex:/^#[0-9a-f]{6}$/i'], 'stages.*.guidance' => 'nullable|string|max:1000', 'stages.*.required_fields' => 'nullable|array']);
        $p = ! empty($d['id']) ? Pipeline::findOrFail($d['id']) : Pipeline::create(['name' => $d['name'], 'position' => Pipeline::count()]);
        $p->update(['name' => $d['name']]);
        $keep = [];
        foreach (array_values($d['stages']) as $i => $s) {
            $row = $p->stages()->find($s['id'] ?? 0) ?? new Stage(['pipeline_id' => $p->id]);
            $row->fill(['name' => $s['name'], 'probability' => $s['probability'], 'rot_days' => $s['rot_days'] ?? 0, 'color' => $s['color'], 'guidance' => $s['guidance'] ?? null, 'required_fields' => array_values(array_intersect($s['required_fields'] ?? [], array_keys(Deals::REQUIRABLE))) ?: null, 'position' => $i])->save();
            $keep[] = $row->id;
        }
        $gone = $p->stages()->whereNotIn('id', $keep)->withCount('deals')->get();
        foreach ($gone as $g) {
            // Deal di tahap yang dihapus pindah ke tahap pertama, tidak ikut hilang.
            Deal::where('stage_id', $g->id)->update(['stage_id' => $keep[0]]);
            $g->delete();
        }

        return $this->done('Pipeline disimpan');
    }

    public function deletePipeline(Pipeline $pipeline)
    {
        abort_if($pipeline->deals()->exists(), 422, 'Pipeline ini masih berisi deal. Pindahkan atau hapus dulu dealnya.');
        abort_if(Pipeline::count() < 2, 422, 'Sisakan minimal satu pipeline.');
        $pipeline->delete();

        return $this->done('Pipeline dihapus');
    }
}
