<?php

namespace App\Http\Controllers\PublicSite;

use App\Models\LeadForm;
use App\Models\Sequence;
use App\Services\Actions;
use App\Services\EventBus;
use App\Services\Notifier;
use App\Services\Sequences;
use App\Services\Timelines;
use App\Services\Visitors;
use App\Support\Phone;
use App\Support\Tenant;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class FormController extends PublicController
{
    private function form(string $slug): LeadForm
    {
        $f = $this->find(LeadForm::class, $slug, 'slug');
        abort_unless($f->is_active, 404);

        return $f;
    }

    public function show(Request $r, string $slug)
    {
        $f = $this->form($slug);
        $f->increment('views');

        return view('public.form', ['f' => $f, 'ws' => Tenant::get(), 'embed' => $r->boolean('tanam')]);
    }

    public function submit(Request $r, string $slug)
    {
        $f = $this->form($slug);
        // Kolom tersembunyi yang hanya diisi robot.
        if (filled($r->input('situs_web'))) {
            return back()->with('selesai', true);
        }
        $rules = $names = [];
        foreach ($f->fields as $x) {
            $need = ! empty($x['required']) ? 'required' : 'nullable';
            $rules[$x['key']] = match ($x['type']) {
                'email' => $need.'|email|max:190', 'number' => $need.'|numeric', 'date' => $need.'|date', 'checkbox' => $need === 'required' ? 'accepted' : 'nullable', 'textarea' => $need.'|string|max:4000',
                'phone' => [$need, 'string', 'max:30', fn ($a, $v, $fail) => filled($v) && ! Phone::normalize($v) ? $fail('Nomor HP belum benar.') : null], default => $need.'|string|max:500',
            };
            $names[$x['key']] = mb_strtolower($x['label']);
        }
        $d = $r->validate($rules, [], $names);
        $by = fn (string $type, array $keys) => collect($f->fields)->first(fn ($x) => $x['type'] === $type || in_array($x['key'], $keys, true));
        $val = fn ($x) => $x ? ($d[$x['key']] ?? null) : null;
        $name = $val(collect($f->fields)->first(fn ($x) => in_array($x['key'], ['nama', 'name'], true) || Str::startsWith(mb_strtolower($x['label']), 'nama')));
        $contact = Visitors::contact($name, $val($by('phone', ['telepon', 'phone'])), $val($by('email', ['email'])), 'formulir', ['city' => $d['kota'] ?? null, 'address' => $d['alamat'] ?? null]);
        $s = $f->settings ?? [];
        $data = collect($f->fields)->mapWithKeys(fn ($x) => [$x['label'] => $x['type'] === 'checkbox' ? (! empty($d[$x['key']]) ? 'Ya' : 'Tidak') : ($d[$x['key']] ?? null)])->filter(fn ($v) => filled($v))->all();
        $f->submissions()->create(['workspace_id' => $f->workspace_id, 'contact_id' => $contact->id, 'data' => $data, 'source_url' => Str::limit((string) $r->headers->get('referer'), 490, ''), 'ip' => $r->ip()]);
        $f->increment('submissions_count');
        Timelines::add($contact, 'form', 'Mengisi formulir '.$f->name, collect($data)->map(fn ($v, $k) => $k.': '.$v)->implode("\n"));
        if (! empty($s['tag'])) {
            $contact->addTag($s['tag']);
        }
        if (! empty($s['owner_id']) && ! $contact->owner_id) {
            $contact->update(['owner_id' => $s['owner_id']]);
        }
        if (! empty($s['create_deal'])) {
            Actions::run('create_deal', $f->name.' {{nama}}', ['contact' => $contact]);
        }
        if (! empty($s['sequence_id']) && ($q = Sequence::find($s['sequence_id']))) {
            Sequences::enroll($q, $contact);
        }
        $contact->owner_id ? Notifier::send($contact->owner_id, 'Formulir baru: '.$f->name, $contact->name, route('contacts.show', $contact)) : Notifier::managers('Formulir baru: '.$f->name, $contact->name, route('contacts.show', $contact));
        EventBus::fire('form.submitted', ['contact' => $contact, 'data' => $data + ['form' => $f->name]]);

        return ! empty($s['redirect']) && ! $r->boolean('tanam') ? redirect()->away($s['redirect']) : back()->with('selesai', true);
    }
}
