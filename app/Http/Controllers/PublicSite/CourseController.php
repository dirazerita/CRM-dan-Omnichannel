<?php

namespace App\Http\Controllers\PublicSite;

use App\Models\Course;
use App\Models\Enrollment;
use App\Services\Courses;
use App\Services\Visitors;
use App\Support\Tenant;
use Illuminate\Http\Request;

class CourseController extends PublicController
{
    public function index(string $slug)
    {
        return view('public.courses', ['ws' => $this->shop($slug), 'rows' => Course::where('is_published', true)->withCount('lessons')->latest('id')->get()]);
    }

    private function course(string $slug): Course
    {
        return Course::where('slug', $slug)->where('is_published', true)->with('lessons')->firstOrFail();
    }

    public function show(Request $r, string $slug, string $course)
    {
        $w = $this->shop($slug);
        $c = $this->course($course);

        return view('public.course', ['ws' => $w, 'c' => $c, 'free' => $c->lessons->where('is_free', true)->firstWhere('id', $r->integer('coba'))]);
    }

    public function enroll(Request $r, string $slug, string $course)
    {
        $this->shop($slug);
        $c = $this->course($course);
        if (filled($r->input('situs_web'))) {
            return back();
        }
        $d = $r->validate(['name' => 'required|string|max:120', 'phone' => 'required|string|max:30', 'email' => 'nullable|email|max:190'], [], ['name' => 'nama', 'phone' => 'nomor WhatsApp']);
        abort_unless(\App\Support\Phone::normalize($d['phone']), 422, 'Nomor WhatsApp belum benar.');
        $k = Visitors::contact($d['name'], $d['phone'], $d['email'] ?? null, 'kelas');
        $had = Enrollment::where('course_id', $c->id)->where('contact_id', $k->id)->where('status', 'active')->first();
        if ($had) {
            // Nomor HP mudah ditebak, jadi tautan peserta lama tidak dibuka di sini, hanya dikirim ke orangnya.
            $sent = Courses::sendLink($had);

            return redirect()->route('public.course', [$slug, $c->slug])->with('ok', $sent ? 'Nomor ini sudah terdaftar. Tautan belajarnya kami kirim lewat chat.' : 'Nomor ini sudah terdaftar. Hubungi kami untuk meminta tautan belajarnya.');
        }
        $e = Courses::enroll($c, $k, $d['name']);

        return $e->status === 'active' ? redirect()->route('public.learn', $e->token)->with('ok', 'Selamat datang. Simpan alamat halaman ini untuk melanjutkan belajar.') : redirect()->route('public.invoice', $e->order->token);
    }

    public function learn(Request $r, string $token)
    {
        $e = $this->find(Enrollment::class, $token)->load('course.lessons', 'contact');
        if ($e->status !== 'active') {
            return $e->order ? redirect()->route('public.invoice', $e->order->token) : abort(404);
        }
        $all = $e->course->lessons;
        $now = $all->firstWhere('id', $r->integer('p')) ?? $all->first(fn ($l) => ! in_array($l->id, $e->done ?? [], true)) ?? $all->first();

        return view('public.learn', ['ws' => Tenant::get(), 'e' => $e, 'c' => $e->course, 'now' => $now, 'next' => $now ? $all->slice($all->search(fn ($l) => $l->id === $now->id) + 1)->first() : null]);
    }

    public function mark(Request $r, string $token)
    {
        $e = $this->find(Enrollment::class, $token)->load('course.lessons', 'contact');
        abort_unless($e->status === 'active', 404);
        $d = $r->validate(['lesson' => 'required|integer', 'done' => 'required|boolean', 'next' => 'nullable|integer']);
        Courses::mark($e, (int) $d['lesson'], (bool) $d['done']);

        return redirect()->route('public.learn', [$token, 'p' => $d['done'] && ! empty($d['next']) ? $d['next'] : $d['lesson']]);
    }

    public function certificate(string $token)
    {
        $e = $this->find(Enrollment::class, $token)->load('course', 'contact');
        abort_unless($e->completed_at && $e->course->certificate, 404);

        return view('public.certificate', ['ws' => Tenant::get(), 'e' => $e]);
    }
}
