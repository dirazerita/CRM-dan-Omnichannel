<?php

namespace App\Http\Controllers;

use App\Models\Contact;
use App\Models\Task;
use App\Services\Timelines;
use Illuminate\Http\Request;

class TaskController extends Controller
{
    private function mine(Request $r)
    {
        // Tanpa izin melihat semua deal, hanya tugas milik sendiri yang terlihat.
        return Task::query()->when(! izin('deals.all'), fn ($q) => $q->where(fn ($w) => $w->where('user_id', $r->user()->id)->orWhere('created_by', $r->user()->id)));
    }

    public function index(Request $r)
    {
        $who = $r->query('siapa', (string) $r->user()->id);
        $q = $this->mine($r)->with('contact', 'deal', 'user')->when($who !== 'semua', fn ($x) => $x->where('user_id', $who))->when($r->query('jenis'), fn ($x, $v) => $x->where('type', $v));
        $data = ['people' => $this->people(), 'contacts' => Contact::orderBy('name')->limit(1000)->pluck('name', 'id'), 'who' => $who, 'cal' => $r->query('tampilan') === 'kalender'];
        if ($data['cal']) {
            $m = \Carbon\Carbon::parse($r->query('bulan', now(tz())->format('Y-m')).'-01', tz());
            $from = $m->copy()->startOfWeek();
            $to = $m->copy()->endOfMonth()->endOfWeek();
            $rows = (clone $q)->whereBetween('due_at', [$from->copy()->utc(), $to->copy()->utc()])->orderBy('due_at')->get()->groupBy(fn ($t) => $t->due_at->copy()->timezone(tz())->format('Y-m-d'));

            return view('tasks.index', $data + ['month' => $m, 'from' => $from, 'to' => $to, 'days' => $rows]);
        }
        $today = now(tz())->endOfDay()->utc();
        $open = (clone $q)->whereNull('done_at')->orderByRaw('due_at is null')->orderBy('due_at')->limit(300)->get();

        return view('tasks.index', $data + ['groups' => ['Terlambat' => $open->filter(fn ($t) => $t->isOverdue()), 'Hari ini' => $open->filter(fn ($t) => $t->due_at && ! $t->isOverdue() && $t->due_at->lte($today)), 'Berikutnya' => $open->filter(fn ($t) => ! $t->due_at || $t->due_at->gt($today))], 'done' => (clone $q)->whereNotNull('done_at')->latest('done_at')->limit(20)->get(),
            'ics' => url('app/tugas/kalender.ics')]);
    }

    private function data(Request $r): array
    {
        $d = $r->validate(['title' => 'required|string|max:190', 'type' => 'required|in:'.implode(',', array_keys(Task::TYPES)), 'user_id' => ['nullable', $this->member()], 'contact_id' => ['nullable', $this->own('contacts')], 'deal_id' => ['nullable', $this->own('deals')], 'due_at' => 'nullable|date', 'duration' => 'nullable|integer|min:5|max:1440', 'priority' => 'nullable|in:low,normal,high,urgent', 'location' => 'nullable|string|max:190', 'remind_minutes' => 'nullable|integer|min:0', 'repeat' => 'nullable|in:daily,weekly,monthly', 'description' => 'nullable|string|max:5000']);

        return ['due_at' => dari_lokal($d['due_at'] ?? null), 'user_id' => $d['user_id'] ?? $r->user()->id, 'duration' => $d['duration'] ?? 30, 'priority' => $d['priority'] ?? 'normal', 'reminded_at' => null] + $d;
    }

    public function store(Request $r)
    {
        $t = Task::create($this->data($r) + ['created_by' => $r->user()->id]);
        if ($t->user_id !== $r->user()->id) {
            \App\Services\Notifier::send($t->user_id, 'Tugas baru: '.$t->title, 'Dari '.$r->user()->name, route('tasks.index'));
        }

        return $this->done('Tugas ditambahkan');
    }

    public function update(Request $r, int $task)
    {
        $this->mine($r)->findOrFail($task)->update($this->data($r));

        return $this->done('Tugas disimpan');
    }

    public function finish(Request $r, int $task)
    {
        $t = $this->mine($r)->findOrFail($task);
        $on = ! $t->done_at;
        $t->update(['done_at' => $on ? now() : null, 'outcome' => $on ? mb_substr((string) $r->input('outcome'), 0, 190) ?: $t->outcome : null]);
        if ($on) {
            $t->contact && Timelines::add($t->contact, 'task', (Task::TYPES[$t->type] ?? 'Tugas').' selesai: '.$t->title, $t->outcome, deal: $t->deal);
            if ($t->repeat && $t->due_at) {
                // Hitung di zona lokal supaya jamnya tetap sama.
                $l = $t->due_at->copy()->timezone(tz());
                $n = match ($t->repeat) {
                    'daily' => $l->addDay(), 'weekly' => $l->addWeek(), default => $l->addMonthNoOverflow()
                };
                Task::create($t->only('title', 'type', 'user_id', 'created_by', 'contact_id', 'deal_id', 'priority', 'duration', 'location', 'remind_minutes', 'repeat', 'description') + ['due_at' => $n->utc()]);
            }
        }

        return $this->done($on ? 'Tugas selesai' : 'Tugas dibuka lagi');
    }

    public function destroy(Request $r, int $task)
    {
        $this->mine($r)->findOrFail($task)->delete();

        return $this->done('Tugas dihapus');
    }

    public function ics(Request $r)
    {
        $esc = fn ($s) => str_replace(["\\", ';', ',', "\n"], ['\\\\', '\;', '\,', '\n'], (string) $s);
        $out = "BEGIN:VCALENDAR\r\nVERSION:2.0\r\nPRODID:-//CRM Omnichannel//ID\r\n";
        foreach (Task::where('user_id', $r->user()->id)->whereNull('done_at')->whereNotNull('due_at')->with('contact')->limit(500)->get() as $t) {
            $out .= "BEGIN:VEVENT\r\nUID:tugas-{$t->id}@crm\r\nDTSTAMP:".now()->utc()->format('Ymd\THis\Z')."\r\nDTSTART:".$t->due_at->format('Ymd\THis\Z')."\r\nDTEND:".$t->due_at->copy()->addMinutes($t->duration)->format('Ymd\THis\Z')."\r\nSUMMARY:".$esc($t->title.($t->contact ? ' - '.$t->contact->name : ''))."\r\n".($t->location ? 'LOCATION:'.$esc($t->location)."\r\n" : '')."END:VEVENT\r\n";
        }

        return response($out."END:VCALENDAR\r\n", 200, ['Content-Type' => 'text/calendar; charset=utf-8', 'Content-Disposition' => 'attachment; filename=tugas.ics']);
    }
}
