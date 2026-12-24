<?php

namespace App\Http\Controllers\PublicSite;

use App\Models\Booking;
use App\Models\Service;
use App\Services\Bookings;
use App\Services\Notifier;
use App\Services\Payments;
use App\Services\Timelines;
use App\Services\Visitors;
use App\Support\Phone;
use App\Support\Tenant;
use Illuminate\Http\Request;

class BookingController extends PublicController
{
    public function index(Request $r, string $slug)
    {
        $w = $this->shop($slug);
        $s = Service::where('is_active', true)->orderBy('name')->get();

        return view('public.booking', ['ws' => $w, 'services' => $s, 'first' => $r->integer('layanan') ?: $s->first()?->id]);
    }

    public function slots(Request $r, string $slug)
    {
        $this->shop($slug);
        $s = Service::where('is_active', true)->findOrFail($r->integer('service'));

        return response()->json(Bookings::slots($s, (string) $r->query('date')));
    }

    public function store(Request $r, string $slug)
    {
        $this->shop($slug);
        $d = $r->validate(['service_id' => 'required|integer', 'date' => 'required|date_format:Y-m-d', 'time' => 'required|date_format:H:i', 'name' => 'required|string|max:120', 'phone' => 'required|string|max:30', 'email' => 'nullable|email|max:190', 'note' => 'nullable|string|max:500'], ['time.required' => 'Pilih jamnya dulu.'], ['name' => 'nama', 'phone' => 'nomor HP']);
        abort_unless(Phone::normalize($d['phone']), 422, 'Nomor HP belum benar.');
        $s = Service::where('is_active', true)->findOrFail($d['service_id']);
        $b = Bookings::create($s, $d['date'].' '.$d['time'], Visitors::contact($d['name'], $d['phone'], $d['email'] ?? null, 'booking'), ['note' => $d['note'] ?? null]);
        abort_unless($b, 422, 'Jam itu baru saja terisi. Pilih jam lain.');
        Notifier::managers('Booking baru: '.$s->name, $d['name'].', '.waktu($b->starts_at), route('bookings.index'));

        return redirect()->route('public.booking.show', $b->token);
    }

    public function show(string $token)
    {
        $b = $this->find(Booking::class, $token);

        return view('public.booking-show', ['b' => $b->load('service', 'user', 'payments'), 'ws' => Tenant::get(), 'methods' => $b->status === 'pending' ? array_diff_key(Payments::methods(), ['manual' => 1]) : []]);
    }

    public function act(Request $r, string $token)
    {
        $b = $this->find(Booking::class, $token);
        $d = $r->validate(['type' => 'required|in:cancel,pay', 'method' => 'required_if:type,pay|nullable|string|max:20']);
        if ($d['type'] === 'cancel') {
            abort_unless(in_array($b->status, ['pending', 'confirmed'], true) && $b->starts_at->isFuture(), 422, 'Jadwal ini tidak bisa dibatalkan lagi.');
            $b->update(['status' => 'cancelled']);
            Timelines::add($b->contact, 'booking', 'Pelanggan membatalkan booking '.$b->service->name);
            Notifier::managers('Booking dibatalkan: '.$b->service->name, ($b->contact?->name ?? '').', '.waktu($b->starts_at), route('bookings.index'));

            return back()->with('ok', 'Jadwal dibatalkan.');
        }
        abort_unless($b->status === 'pending' && $d['method'] !== 'manual', 422, 'Jadwal ini tidak menunggu pembayaran.');
        try {
            $p = Payments::start($b, $d['method']);
        } catch (\RuntimeException $e) {
            report($e);
            abort(422, 'Cara bayar ini sedang bermasalah. Coba cara lain atau hubungi kami.');
        }

        return redirect()->away($p->url);
    }
}
