<?php

namespace App\Http\Controllers;

use App\Models\LeadForm;
use App\Support\Meta;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class FormController extends Controller
{
    public const TYPES = ['text' => 'Teks pendek', 'textarea' => 'Teks panjang', 'phone' => 'Nomor HP', 'email' => 'Email', 'number' => 'Angka', 'date' => 'Tanggal', 'select' => 'Pilihan', 'checkbox' => 'Centang'];

    public function index()
    {
        return view('forms.index', ['rows' => LeadForm::latest('id')->get()]);
    }

    public function store(Request $r)
    {
        $d = $r->validate(['name' => 'required|string|max:100']);
        $f = LeadForm::create(['name' => $d['name'], 'slug' => Str::slug($d['name']).'-'.Str::lower(Str::random(5)), 'headline' => $d['name'], 'fields' => [['key' => 'nama', 'label' => 'Nama', 'type' => 'text', 'required' => true], ['key' => 'telepon', 'label' => 'Nomor WhatsApp', 'type' => 'phone', 'required' => true]], 'settings' => ['thanks' => 'Terima kasih. Kami segera menghubungi Anda.']]);

        return redirect()->route('forms.edit', $f);
    }

    public function edit(LeadForm $form)
    {
        return view('forms.edit', ['f' => $form, 'subs' => $form->submissions()->with('contact')->latest('id')->paginate(25), 'people' => $this->people(), 'lists' => Meta::lists()]);
    }

    public function update(Request $r, LeadForm $form)
    {
        $d = $r->validate(['name' => 'required|string|max:100', 'headline' => 'nullable|string|max:150', 'description' => 'nullable|string|max:2000', 'is_active' => 'boolean', 'fields' => 'required|array|min:1|max:40', 'fields.*.key' => 'required|string|max:40', 'fields.*.label' => 'required|string|max:150', 'fields.*.type' => 'required|in:'.implode(',', array_keys(self::TYPES)), 'fields.*.options' => 'nullable|string|max:2000', 'settings.thanks' => 'nullable|string|max:500', 'settings.redirect' => 'nullable|url|starts_with:https://|max:500', 'settings.tag' => 'nullable|string|max:60', 'settings.owner_id' => ['nullable', $this->member()], 'settings.create_deal' => 'boolean', 'settings.sequence_id' => ['nullable', $this->own('sequences')]]);
        $d['fields'] = collect($d['fields'])->map(fn ($x, $i) => ['key' => Str::slug($x['key'], '_') ?: 'isian_'.$i, 'required' => (bool) $r->input("fields.$i.required")] + $x)->values()->all();
        $form->update($d);

        return $this->done('Formulir disimpan');
    }

    public function destroy(LeadForm $form)
    {
        $form->delete();

        return redirect()->route('forms.index')->with('ok', 'Formulir dihapus');
    }
}
