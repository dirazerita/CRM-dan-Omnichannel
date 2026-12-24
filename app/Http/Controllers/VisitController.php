<?php

namespace App\Http\Controllers;

use App\Models\Contact;
use App\Models\Visit;
use App\Services\Timelines;
use App\Support\Geo;
use App\Support\Tenant;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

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
        $c = $v->contact ?? Contact::find($v->contact_id);
        $far = null;
        if ($c?->lat !== null && $c?->lng !== null) {
            $far = Geo::meters((float) $c->lat, (float) $c->lng, (float) $d['lat'], (float) $d['lng']);
        } elseif ($c && ($d['accuracy'] ?? 999) <= 100) {
            // Kunjungan pertama dengan GPS yang cukup tepat menjadi titik pelanggan.
            $c->update(['lat' => $d['lat'], 'lng' => $d['lng']]);
            $far = 0;
        }
        $radius = (int) Tenant::setting('sales.visit_radius', 200);
        // Ketepatan GPS ikut dihitung supaya sinyal yang meleset tidak dianggap curang.
        $out = $radius > 0 && $far !== null && $far - min(200, (int) ($d['accuracy'] ?? 0)) > $radius;
        abort_if($out && Tenant::setting('sales.visit_strict'), 422, 'Anda masih '.jarak($far).' dari titik '.$c->name.'. Check-in hanya boleh dalam '.jarak($radius).'.');
        $v->fill(['distance' => $far, 'is_outside' => $out, 'checked_in_at' => $at, 'in_lat' => $d['lat'], 'in_lng' => $d['lng'], 'in_accuracy' => $d['accuracy'] ?? null, 'client_uuid' => $d['client_uuid']])->save();

        return $this->done($out ? 'Check-in tercatat, tetapi '.jarak($far).' dari titik pelanggan' : 'Check-in tercatat');
    }

    public function checkOut(Request $r, int $visit)
    {
        $v = Visit::where('user_id', $r->user()->id)->whereNotNull('checked_in_at')->whereNull('checked_out_at')->findOrFail($visit);
        $d = $r->validate(['result' => 'required|string|max:5000', 'photo' => 'nullable|image|mimes:jpg,jpeg,png,webp|max:10240', 'lat' => 'nullable|numeric|between:-90,90', 'lng' => 'nullable|numeric|between:-180,180', 'signer_name' => 'required_with:signature|nullable|string|max:120', 'signature' => ['nullable', 'string', 'max:400000', 'regex:/^data:image\/png;base64,[A-Za-z0-9+\/=]+$/']], ['signer_name.required_with' => 'Tulis nama orang yang tanda tangan.', 'result.required' => 'Tulis hasil kunjungannya.']);
        $sign = null;
        if (! empty($d['signature'])) {
            $png = base64_decode(substr($d['signature'], 22), true);
            abort_unless($png && str_starts_with($png, "\x89PNG") && @getimagesizefromstring($png), 422, 'Tanda tangan tidak terbaca. Coba ulangi.');
            Storage::disk('public')->put($sign = 'kunjungan/'.Tenant::id().'/ttd-'.Str::random(32).'.png', $png);
        }
        $v->update(['signature_path' => $sign, 'signer_name' => $sign ? $d['signer_name'] : null, 'checked_out_at' => now(), 'out_lat' => $d['lat'] ?? null, 'out_lng' => $d['lng'] ?? null, 'result' => $d['result'], 'photo_path' => $r->hasFile('photo') ? $r->file('photo')->store('kunjungan/'.Tenant::id(), 'public') : null]);
        Timelines::add($v->contact, 'visit', 'Kunjungan selesai'.($v->purpose ? ': '.$v->purpose : ''), $d['result']);

        return $this->done('Kunjungan selesai');
    }

    /** Urutkan kunjungan hari itu dari posisi sekarang. */
    public function route(Request $r)
    {
        $d = $r->validate(['lat' => 'required|numeric|between:-90,90', 'lng' => 'required|numeric|between:-180,180', 'date' => 'nullable|date']);
        $day = Carbon::parse($d['date'] ?? now(tz())->toDateString(), tz());
        $rows = Visit::where('user_id', $r->user()->id)->whereNull('checked_in_at')->where(fn ($q) => $q->whereNull('planned_at')->orWhereBetween('planned_at', [$day->copy()->startOfDay()->utc(), $day->copy()->endOfDay()->utc()]))->with('contact')->limit(40)->get()->filter->contact;
        [$ok, $no] = $rows->partition(fn ($v) => $v->contact->lat !== null && $v->contact->lng !== null);
        [$stops, $m] = Geo::route((float) $d['lat'], (float) $d['lng'], $ok->map(fn ($v) => ['lat' => (float) $v->contact->lat, 'lng' => (float) $v->contact->lng, 'id' => $v->id, 'name' => $v->contact->name, 'purpose' => $v->purpose, 'time' => $v->planned_at ? waktu($v->planned_at, 'H:i') : null])->values()->all());
        $pt = fn ($s) => $s['lat'].','.$s['lng'];
        // Google Maps menerima paling banyak sembilan titik antara, jadi rute panjang dipecah.
        $links = [];
        $from = $d['lat'].','.$d['lng'];
        foreach (array_chunk($stops, 10) as $part) {
            $links[] = 'https://www.google.com/maps/dir/?'.http_build_query(array_filter(['api' => 1, 'origin' => $from, 'destination' => $pt(end($part)), 'waypoints' => implode('|', array_map($pt, array_slice($part, 0, -1)))]));
            $from = $pt(end($part));
        }

        return ['stops' => array_map(fn ($s) => ['leg' => jarak($s['leg'])] + $s, $stops), 'total' => jarak($m), 'links' => $links, 'missing' => $no->map(fn ($v) => ['id' => $v->id, 'name' => $v->contact->name])->values()];
    }
}
