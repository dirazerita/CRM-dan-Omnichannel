<?php

namespace App\Services;

use App\Models\Booking;
use App\Models\Contact;
use App\Models\Service;
use App\Omni\Outbound;
use App\Support\BusinessHours;
use App\Support\Tenant;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class Bookings
{
    public const STATUSES = ['pending' => 'Menunggu bayar', 'confirmed' => 'Terkonfirmasi', 'done' => 'Selesai', 'no_show' => 'Tidak datang', 'cancelled' => 'Dibatalkan'];

    /** Waktu kosong (jam lokal) untuk satu tanggal. @return list<string> */
    public static function slots(Service $s, string $date): array
    {
        try {
            $day = Carbon::parse($date, tz())->startOfDay();
        } catch (\Throwable) {
            return [];
        }
        $range = BusinessHours::range($day);
        if (! $range || $day->lt(now(tz())->startOfDay()) || $day->gt(now(tz())->addDays(90))) {
            return [];
        }
        $out = [];
        $step = max(15, $s->duration + $s->buffer);
        for ($t = $range[0]->copy(); $t->copy()->addMinutes($s->duration)->lte($range[1]); $t->addMinutes($step)) {
            if ($t->gt(now()->addMinutes(30)) && self::freeStaff($s, $t->copy()->utc()) !== null) {
                $out[] = $t->format('H:i');
            }
        }

        return $out;
    }

    /** ID petugas yang kosong, 0 bila layanan tanpa petugas, null bila penuh. */
    public static function freeStaff(Service $s, Carbon $start): ?int
    {
        $end = $start->copy()->addMinutes($s->duration + $s->buffer);
        $busy = Booking::whereIn('status', ['pending', 'confirmed'])->where('starts_at', '<', $end)->where('ends_at', '>', $start);
        $staff = array_filter($s->staff_ids ?? []);
        if (! $staff) {
            return (clone $busy)->where('service_id', $s->id)->count() < $s->capacity ? 0 : null;
        }
        foreach ($staff as $id) {
            if ((clone $busy)->where('user_id', $id)->count() < $s->capacity) {
                return (int) $id;
            }
        }

        return null;
    }

    public static function create(Service $s, string $localTime, ?Contact $contact, array $data = []): ?Booking
    {
        $local = Carbon::parse($localTime, tz());
        // Hanya terima jam yang memang ditawarkan.
        if (empty($data['force']) && ! in_array($local->format('H:i'), self::slots($s, $local->toDateString()), true)) {
            return null;
        }
        unset($data['force']);
        $b = DB::transaction(function () use ($s, $local, $contact, $data) {
            Service::lockForUpdate()->find($s->id);
            $start = $local->copy()->utc();
            $staff = self::freeStaff($s, $start);
            if ($staff === null) {
                return null;
            }

            return Booking::create($data + ['token' => Str::random(32), 'service_id' => $s->id, 'contact_id' => $contact?->id, 'user_id' => $staff ?: null, 'starts_at' => $start, 'ends_at' => $start->copy()->addMinutes($s->duration + $s->buffer), 'status' => $s->deposit > 0 && empty($data['conversation_id']) ? 'pending' : 'confirmed']);
        });
        if (! $b) {
            return null;
        }
        $b->refresh();
        Timelines::add($contact, 'booking', 'Booking '.$s->name.' '.waktu($b->starts_at));
        if ($b->user_id) {
            Notifier::send($b->user_id, 'Booking baru: '.$s->name, ($contact?->name ?? '').' '.waktu($b->starts_at), route('bookings.index'));
        }
        EventBus::fire('booking.created', ['booking' => $b, 'conversation' => $b->conversation]);

        return $b;
    }

    /** Pengingat H-1 dan lepas booking yang tidak dibayar. */
    public static function remind(): void
    {
        $hours = (int) Tenant::setting('booking.remind_hours', 24);
        foreach (Booking::where('status', 'confirmed')->whereNull('reminded_at')->whereBetween('starts_at', [now(), now()->addHours($hours)])->with('contact', 'service')->limit(100)->get() as $b) {
            $b->update(['reminded_at' => now()]);
            if ($b->created_at->gt(now()->subHours(2)) || ! $b->contact) {
                continue;
            }
            $ch = Actions::defaultChannel($b->contact);
            $c = $b->conversation ?? ($ch ? Outbound::conversationFor($b->contact, $ch) : null);
            if ($c) {
                Outbound::send($c, ['body' => "Halo {$b->contact->firstName()}, kami mengingatkan jadwal {$b->service->name} Anda pada ".waktu($b->starts_at, 'l, j F Y H:i').'. Balas pesan ini bila perlu mengubah jadwal.'], ['sender_type' => 'bot']);
            }
        }
        Booking::where('status', 'pending')->where('created_at', '<', now()->subDay())->update(['status' => 'cancelled']);
    }
}
