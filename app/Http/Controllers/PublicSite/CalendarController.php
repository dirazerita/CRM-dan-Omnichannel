<?php

namespace App\Http\Controllers\PublicSite;

use App\Models\Booking;
use App\Models\Task;
use App\Models\User;
use App\Models\Workspace;
use App\Support\Tenant;
use Carbon\Carbon;
use Illuminate\Support\Facades\URL;

/** Kalender pribadi berformat iCalendar, untuk dilanggan dari Google Calendar, Outlook, atau HP. */
class CalendarController extends PublicController
{
    /** Mengganti kata sandi membuat alamat lama tidak berlaku. */
    private static function version(User $u): string
    {
        return substr(hash('sha256', $u->password.config('app.key')), 0, 16);
    }

    public static function url(User $u, Workspace $w): string
    {
        return URL::signedRoute('public.calendar', ['workspace' => $w->id, 'user' => $u->id, 'v' => self::version($u)]);
    }

    public function show(int $workspace, int $user, string $v)
    {
        $w = Workspace::findOrFail($workspace);
        $u = $w->activeUsers()->where('users.id', $user)->firstOrFail();
        abort_unless(hash_equals(self::version($u), $v), 404);
        Tenant::set($w);
        $rows = Task::with('contact')->where('user_id', $u->id)->whereNull('done_at')->where('due_at', '>', now()->subDays(30))->limit(500)->get()
            ->map(fn ($t) => ['tugas-'.$t->id, $t->due_at, $t->due_at->copy()->addMinutes(30), $t->title, $t->contact?->name, $t->updated_at]);
        $rows = $rows->concat(Booking::with('service', 'contact')->where('user_id', $u->id)->whereIn('status', ['pending', 'confirmed'])->where('starts_at', '>', now()->subDays(30))->limit(500)->get()
            ->map(fn ($b) => ['booking-'.$b->id, $b->starts_at, $b->ends_at, 'Booking: '.$b->service?->name, $b->contact?->name, $b->updated_at]));
        $z = fn (Carbon $d) => $d->copy()->utc()->format('Ymd\THis\Z');
        $esc = fn (?string $s) => str_replace(['\\', ';', ',', "\r", "\n"], ['\\\\', '\;', '\,', '', '\n'], (string) $s);
        $out = ['BEGIN:VCALENDAR', 'VERSION:2.0', 'PRODID:-//CRM Omnichannel//ID', 'CALSCALE:GREGORIAN', 'X-WR-CALNAME:'.$esc($w->name)];
        foreach ($rows as [$id, $from, $to, $title, $who, $at]) {
            array_push($out, 'BEGIN:VEVENT', 'UID:'.$id.'@'.parse_url(config('app.url'), PHP_URL_HOST), 'DTSTAMP:'.$z($at), 'DTSTART:'.$z($from), 'DTEND:'.$z($to), 'SUMMARY:'.$esc($title), 'DESCRIPTION:'.$esc($who ? 'Pelanggan: '.$who : ''), 'END:VEVENT');
        }
        $out[] = 'END:VCALENDAR';
        // Baris iCalendar paling panjang 75 byte.
        $fold = fn ($l) => strlen($l) <= 74 ? $l : implode("\r\n ", mb_str_split($l, 24));

        return response(implode("\r\n", array_map($fold, $out))."\r\n")->header('Content-Type', 'text/calendar; charset=utf-8')->header('Cache-Control', 'private, max-age=900');
    }
}
