<?php

namespace App\Http\Controllers;

use App\Ai\Assist;
use App\Models\Conversation;
use App\Models\QaCriterion;
use App\Models\QaReview;
use Illuminate\Http\Request;

class QaController extends Controller
{
    public function index(Request $r)
    {
        $month = QaReview::where('created_at', '>=', now()->subDays(30));

        return view('qa.index', ['rows' => QaReview::with('conversation.contact', 'conversation.channel', 'user', 'reviewer')->when($r->query('agen'), fn ($q, $v) => $q->where('user_id', $v))->latest('id')->paginate(25)->withQueryString(), 'criteria' => QaCriterion::orderBy('id')->get(), 'people' => $this->people(), 'avg' => (clone $month)->avg('total'), 'n' => (clone $month)->count(),
            'agents' => (clone $month)->selectRaw('user_id, avg(total) a, count(*) n')->groupBy('user_id')->with('user')->orderByDesc('a')->get(), 'todo' => Conversation::where('status', 'resolved')->whereNotNull('last_inbound_at')->whereDoesntHave('qaReviews')->with('contact', 'channel', 'assignee')->latest('resolved_at')->limit(15)->get()]);
    }

    public function auto(Request $r)
    {
        $n = 0;
        foreach (Conversation::where('status', 'resolved')->whereNotNull('last_inbound_at')->whereDoesntHave('qaReviews')->latest('resolved_at')->limit(10)->get() as $c) {
            try {
                Assist::review($c);
                $n++;
            } catch (\Throwable $e) {
                report($e);

                return back()->with('gagal', $n.' dinilai, lalu berhenti karena layanan AI bermasalah.');
            }
        }

        return $this->done($n ? $n.' percakapan dinilai' : 'Semua percakapan sudah dinilai');
    }

    public function store(Request $r, Conversation $conversation)
    {
        $d = $r->validate(['scores' => 'required|array', 'scores.*' => 'required|integer|between:0,100', 'notes' => 'nullable|string|max:3000']);
        $c = QaCriterion::get();
        $agent = $conversation->messages()->where('direction', 'out')->where('sender_type', 'user')->latest('id')->value('user_id') ?? $conversation->assignee_id;
        Assist::saveReview($conversation, $agent, $c->filter(fn ($k) => isset($d['scores'][$k->id]))->mapWithKeys(fn ($k) => [$k->name => (int) $d['scores'][$k->id]])->all(), $c, $d['notes'] ?? null, 'manual');

        return $this->done('Penilaian disimpan');
    }
}
