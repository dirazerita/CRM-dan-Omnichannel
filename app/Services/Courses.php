<?php

namespace App\Services;

use App\Models\Contact;
use App\Models\Course;
use App\Models\Enrollment;
use App\Models\Order;
use App\Omni\Outbound;
use Illuminate\Support\Str;

class Courses
{
    /** Daftarkan peserta. Kelas berbayar baru terbuka setelah pesanannya lunas. */
    public static function enroll(Course $c, Contact $k, ?string $name = null): Enrollment
    {
        $e = Enrollment::firstOrCreate(['course_id' => $c->id, 'contact_id' => $k->id], ['name' => $name ?? $k->name, 'token' => Str::random(40), 'status' => $c->price > 0 ? 'pending' : 'active', 'done' => []]);
        if ($e->wasRecentlyCreated) {
            Timelines::add($k, 'form', 'Mendaftar kelas '.$c->title);
        }
        if ($e->status === 'pending' && (! $e->order || $e->order->status === 'cancelled')) {
            $o = Orders::create($k, [['name' => 'Kelas '.$c->title, 'qty' => 1, 'price' => $c->price]], ['source' => 'toko', 'ship_name' => $name ?? $k->name, 'note' => 'Pendaftaran kelas']);
            $e->update(['order_id' => $o->id]);
            $e->setRelation('order', $o);
        }

        return $e;
    }

    public static function paid(Order $o): void
    {
        foreach (Enrollment::where('order_id', $o->id)->where('status', 'pending')->with('course', 'contact')->get() as $e) {
            $e->update(['status' => 'active']);
            self::sendLink($e);
        }
    }

    public static function sendLink(Enrollment $e): bool
    {
        $ch = $e->contact ? Actions::defaultChannel($e->contact) : null;
        if (! $ch) {
            return false;
        }
        Outbound::send(Outbound::conversationFor($e->contact, $ch), ['body' => 'Kelas '.$e->course->title." sudah terbuka untuk Anda. Belajar di sini:\n".$e->url()], ['sender_type' => 'bot']);

        return true;
    }

    public static function mark(Enrollment $e, int $lesson, bool $done): void
    {
        abort_unless($e->course->lessons->contains('id', $lesson), 404);
        $list = collect($e->done ?? [])->reject(fn ($x) => $x === $lesson)->when($done, fn ($c) => $c->push($lesson))->values()->all();
        $e->update(['done' => $list]);
        if ($e->progress() === 100 && ! $e->completed_at) {
            $e->update(['completed_at' => now()]);
            Timelines::add($e->contact, 'form', 'Menyelesaikan kelas '.$e->course->title);
        }
    }
}
