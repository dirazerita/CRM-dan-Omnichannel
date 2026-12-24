<?php

namespace App\Http\Controllers;

use App\Models\Contact;
use App\Models\Course;
use App\Models\Enrollment;
use App\Models\Lesson;
use App\Omni\Media;
use App\Services\Courses;
use App\Support\Tenant;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class CourseController extends Controller
{
    public function index()
    {
        return view('courses.index', ['rows' => Course::withCount(['lessons', 'enrollments', 'enrollments as done_count' => fn ($q) => $q->whereNotNull('completed_at')])->latest('id')->get()]);
    }

    public function store(Request $r)
    {
        $t = $r->validate(['title' => 'required|string|max:150'])['title'];
        $s = Str::limit(Str::slug($t) ?: 'kelas', 80, '');
        $c = Course::create(['title' => $t, 'slug' => Course::where('slug', $s)->exists() ? $s.'-'.Str::lower(Str::random(4)) : $s]);

        return redirect()->route('courses.edit', $c);
    }

    public function edit(Course $course)
    {
        return view('courses.edit', ['c' => $course->load('lessons'), 'rows' => $course->enrollments()->with('contact', 'order', 'course.lessons')->latest('id')->paginate(30), 'contacts' => Contact::where('is_group', false)->orderBy('name')->limit(1000)->pluck('name', 'id')]);
    }

    public function update(Request $r, Course $course)
    {
        $d = $r->validate(['title' => 'required|string|max:150', 'description' => 'nullable|string|max:5000', 'price' => 'required|numeric|min:0', 'is_published' => 'boolean', 'certificate' => 'boolean', 'cover' => 'nullable|image|mimes:jpg,jpeg,png,webp|max:4096']);
        abort_if($r->boolean('is_published') && $course->lessons()->doesntExist(), 422, 'Tambahkan paling sedikit satu pelajaran sebelum membuka kelas.');
        if ($r->hasFile('cover')) {
            $d['cover_path'] = Media::upload($r->file('cover'), Tenant::id())['path'];
        }
        unset($d['cover']);
        $course->update(['is_published' => $r->boolean('is_published'), 'certificate' => $r->boolean('certificate')] + $d);

        return $this->done('Kelas disimpan');
    }

    public function lesson(Request $r, Course $course)
    {
        $d = $r->validate(['id' => 'nullable|integer', 'section' => 'nullable|string|max:120', 'title' => 'required|string|max:190', 'video_url' => 'nullable|url:http,https|max:500', 'body' => 'nullable|string|max:60000', 'is_free' => 'boolean']);
        $l = $course->lessons()->find($d['id'] ?? 0) ?? new Lesson(['course_id' => $course->id, 'position' => (int) $course->lessons()->max('position') + 1]);
        $l->fill(['is_free' => $r->boolean('is_free')] + collect($d)->except('id')->all())->save();

        return $this->done('Pelajaran disimpan');
    }

    public function order(Request $r, Course $course)
    {
        foreach ($r->validate(['ids' => 'required|array|max:500', 'ids.*' => 'integer'])['ids'] as $i => $id) {
            $course->lessons()->where('id', $id)->update(['position' => $i]);
        }

        return $this->done('Urutan disimpan');
    }

    public function deleteLesson(Course $course, int $lesson)
    {
        $course->lessons()->findOrFail($lesson)->delete();

        return $this->done('Pelajaran dihapus');
    }

    /** Daftarkan peserta sendiri, misalnya yang membayar di luar aplikasi. */
    public function enroll(Request $r, Course $course)
    {
        $d = $r->validate(['contact_id' => ['required', $this->own('contacts')]]);
        $e = Enrollment::firstOrCreate(['course_id' => $course->id, 'contact_id' => $d['contact_id']], ['token' => Str::random(40), 'done' => []]);
        $e->update(['status' => 'active']);

        return $this->done(Courses::sendLink($e) ? 'Peserta didaftarkan dan tautannya dikirim' : 'Peserta didaftarkan. Kontak ini belum punya kanal, jadi salin tautannya.');
    }

    public function destroy(Course $course)
    {
        abort_if($course->enrollments()->where('status', 'active')->exists(), 422, 'Kelas ini sudah punya peserta. Tutup saja dari umum supaya peserta lama tetap bisa belajar.');
        $course->delete();

        return redirect()->route('courses.index')->with('ok', 'Kelas dihapus');
    }
}
