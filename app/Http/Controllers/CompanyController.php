<?php

namespace App\Http\Controllers;

use App\Models\Attachment;
use App\Models\Company;
use App\Models\Note;
use App\Support\Audit;
use App\Support\CustomFields;
use Illuminate\Http\Request;

class CompanyController extends Controller
{
    public function index(Request $r)
    {
        return view('contacts.companies', ['rows' => Company::with('owner')->withCount('contacts')->withSum(['deals as open_value' => fn ($q) => $q->where('status', 'open')], 'value')->withSum(['deals as won_value' => fn ($q) => $q->where('status', 'won')], 'value')
            ->when($r->query('q'), fn ($q, $v) => $q->where(fn ($w) => $w->where('name', 'like', "%{$v}%")->orWhere('city', 'like', "%{$v}%")->orWhere('industry', 'like', "%{$v}%")))->orderBy('name')->paginate(30)->withQueryString(), 'people' => $this->people(), 'fields' => CustomFields::of('company'), 'parents' => Company::orderBy('name')->pluck('name', 'id')]);
    }

    public function show(Company $company)
    {
        $company->load('owner', 'parent', 'children', 'contacts.stage', 'deals.stage');

        return view('contacts.company', ['c' => $company, 'notes' => Note::where('notable_type', 'company')->where('notable_id', $company->id)->with('user')->latest('id')->get(), 'files' => Attachment::where('attachable_type', 'company')->where('attachable_id', $company->id)->with('user')->latest('id')->get(), 'people' => $this->people(), 'fields' => CustomFields::of('company'), 'parents' => Company::where('id', '!=', $company->id)->orderBy('name')->pluck('name', 'id')]);
    }

    private function data(Request $r, ?Company $c = null): array
    {
        $d = $r->validate(['name' => 'required|string|max:150', 'industry' => 'nullable|string|max:100', 'website' => 'nullable|url|max:190', 'phone' => 'nullable|string|max:30', 'email' => 'nullable|email|max:190', 'city' => 'nullable|string|max:100', 'address' => 'nullable|string|max:1000', 'employees' => 'nullable|integer|min:0', 'owner_id' => ['nullable', $this->member()], 'parent_id' => ['nullable', $this->own('companies'), 'not_in:'.($c?->id ?? 0)], 'custom' => 'nullable|array']);
        $d['custom'] = CustomFields::read('company', $d['custom'] ?? null, $c?->custom);

        return $d;
    }

    public function store(Request $r)
    {
        return redirect()->route('companies.show', Company::create($this->data($r) + ['owner_id' => $r->user()->id]))->with('ok', 'Perusahaan ditambahkan');
    }

    public function update(Request $r, Company $company)
    {
        $company->update($this->data($r, $company));

        return $this->done('Perusahaan disimpan');
    }

    public function destroy(Company $company)
    {
        Audit::log('hapus', $company, 'Menghapus perusahaan '.$company->name);
        $company->contacts()->update(['company_id' => null]);
        $company->deals()->update(['company_id' => null]);
        $company->delete();

        return redirect()->route('companies.index')->with('ok', 'Perusahaan dihapus');
    }
}
