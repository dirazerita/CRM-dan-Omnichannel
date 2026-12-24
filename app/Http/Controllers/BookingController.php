<?php

namespace App\Http\Controllers;

use App\Models\Booking;
use App\Models\Contact;
use App\Models\Service;
use App\Services\Bookings;
use App\Services\Timelines;
use App\Support\Tenant;
use Carbon\Carbon;
use Illuminate\Http\Request;

class BookingController extends Controller
{
    public function index(Request $r)
    {
        try {
            $from = Carbon::parse($r->query('mulai', 'now'), tz())->startOfWeek();
        } catch (\Throwable) {
            $from = now(tz())->startOfWeek();
        }

        return view('bookings.index', ['from' => $from, 'rows' => Booking::with('service', 'contact', 'user')->whereBetween('starts_at', [$from->copy()->utc(), $from->copy()->addDays(7)->utc()])->orderBy('starts_at')->get()->groupBy(fn ($b) => $b->starts_at->setTimezone(tz())->toDateString()), 'services' => Service::where('is_active', true)->get(), 'contacts' => Contact::orderBy('name')->limit(2000)->pluck('name', 'id'), 'people' => $this->people(), 'url' => route('public.booking', Tenant::get()->slug)]);
    }

    public function store(Request $r)
    {
        $d = $r->validate(['service_id' => ['required', $this->own('services')], 'contact_id' => ['required', $this->own('contacts')], 'starts_at' => 'required|date', 'note' => 'nullable|string|max:1000', 'force' => 'boolean']);
        $b = Bookings::create(Service::find($d['service_id']), $d['starts_at'], Contact::find($d['contact_id']), ['note' => $d['note'] ?? null, 'force' => $r->boolean('force'), 'status' => 'confirmed']);

        return $b ? $this->done('Booking dibuat') : back()->withInput()->with('gagal', 'Jam itu sudah penuh atau di luar jam layanan.')->with('modal', 'baru');
    }

    public function status(Request $r, Booking $booking)
    {
        $d = $r->validate(['status' => 'required|in:'.implode(',', array_keys(Bookings::STATUSES)), 'user_id' => ['nullable', $this->member()]]);
        $booking->update(array_filter($d));
        Timelines::add($booking->contact, 'booking', 'Booking '.$booking->service->name.': '.Bookings::STATUSES[$d['status']]);

        return $this->done('Booking: '.Bookings::STATUSES[$d['status']]);
    }
}
