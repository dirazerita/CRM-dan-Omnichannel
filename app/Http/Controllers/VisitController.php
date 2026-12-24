<?php

namespace App\Http\Controllers;

use App\Models\Contact;
use App\Models\Visit;
use App\Services\Timelines;
use App\Support\Tenant;
use Carbon\Carbon;
use Illuminate\Http\Request;

class VisitController extends Controller
{
    private function rows(Request $r)
    {
        return Visit::query()->when(! izin('deals.all'), fn ($q) => $q->where('user_id', $r->user()->id));
    }

    public function index(Request $r)
    {
        return view('visits.index', ['open' => Visit::where('user_id', $r->user()->id)->whereNotNull('checked_in_at')->whereNull('checked_out_at')->with('contact')->latest('checked_in_at')->first(), 'planned' => $this->rows($r)->whereNull('checked_in_at')->with('contact', 'user')->orderBy('planned_at')->get(), 'done' => $this->rows($r)->whereNotNull('checked_out_at')->with('contact', 'user')->latest('checked_in_at')->paginate(30), 'contacts' => Contact::orderBy('name')->limit(1000)->pluck('name', 'id'), 'people' => $this->people()]);
    }

    public function plan(Request $r)
    {
        $d = $r->validate(['contact_id' => ['required', $this->own('contacts')], 'purpose' => 'nullable|string|max:190', 'planned_at' => 'required|date', 'user_id' => ['nullable', $this->member()]]);
        Visit::create(['user_id' => izin('deals.all') ? ($d['user_id'] ?? $r->user()->id) : $r->user()->id, 'planned_at' => dari_lokal($d['planned_at'])] + $d);

        return $this->done('Kunjungan dijadwalkan');
    }

    public function checkIn(Request $r)
    {
        $d = $r->validate(['visit_id' => ['nullable', $this->own('visits')], 'contact_id' => ['nullable', $this->own('contacts')], 'purpose' => 'nullable|string|max:190', 'lat' => 'required|numeric|between:-90,90', 'lng' => 'required|numeric|between:-180,180', 'accuracy' => 'nullable|integer|min:0', 'at' => 'nullable|date', 'client_uuid' => 'required|uuid']);
        if (Visit::withoutGlobalScope('workspace')->where('client_uuid', $d['client_uuid'])->exists()) {
            return $this->done('Sudah tercatat');
        }
        abort_unless(! empty($d['visit_id']) || ! empty($d['contact_id']), 422, 'Pilih pelanggan yang dikunjungi.');
        // Waktu dari perangkat hanya dipakai untuk check-in luring yang masuk akal.
        $at = isset($d['at']) ? Carbon::parse($d['at'])->utc() : now();
        $at = $at->isFuture() || $at->lt(now()->subDays(3)) ? now() : $at;
        $v = ! empty($d['visit_id']) ? Visit::where('user_id', $r->user()->id)->whereNull('checked_in_at')->findOrFail($d['visit_id']) : new Visit(['user_id' => $r->user()->id, 'contact_id' => $d['contact_id'], 'purpose' => $d['purpose'] ?? null]);
        $v->fill(['checked_in_at' => $at, 'in_lat' => $d['lat'], 'in_lng' => $d['lng'], 'in_accuracy' => $d['accuracy'] ?? null, 'client_uuid' => $d['client_uuid']])->save();

        return $this->done('Check-in tercatat');
    }

    public function checkOut(Request $r, int $visit)
    {
        $v = Visit::where('user_id', $r->user()->id)->whereNotNull('checked_in_at')->whereNull('checked_out_at')->findOrFail($visit);
        $d = $r->validate(['result' => 'required|string|max:5000', 'photo' => 'nullable|image|mimes:jpg,jpeg,png,webp|max:10240', 'lat' => 'nullable|numeric|between:-90,90', 'lng' => 'nullable|numeric|between:-180,180'], ['result.required' => 'Tulis hasil kunjungannya.']);
        $v->update(['checked_out_at' => now(), 'out_lat' => $d['lat'] ?? null, 'out_lng' => $d['lng'] ?? null, 'result' => $d['result'], 'photo_path' => $r->hasFile('photo') ? $r->file('photo')->store('kunjungan/'.Tenant::id(), 'public') : null]);
        Timelines::add($v->contact, 'visit', 'Kunjungan selesai'.($v->purpose ? ': '.$v->purpose : ''), $d['result']);

        return $this->done('Kunjungan selesai');
    }
}
