<?php

namespace App\Http\Controllers;

use App\Models\ForumPost;
use App\Models\ForumTopic;
use App\Support\Audit;
use App\Support\Tenant;
use Illuminate\Http\Request;

class ForumController extends Controller
{
    public function index(Request $r)
    {
        $view = array_key_exists((string) $r->query('view'), ForumTopic::STATUSES) ? $r->query('view') : 'open';

        return view('forum.index', ['on' => (bool) Tenant::setting('community.on'), 'view' => $view, 'counts' => ForumTopic::selectRaw('status, count(*) n')->groupBy('status')->pluck('n', 'status'), 'posts' => ForumPost::where('status', 'pending')->with('topic')->latest('id')->limit(100)->get(),
            'rows' => ForumTopic::where('status', $view)->with('contact')->orderByDesc('is_pinned')->latest('last_at')->paginate(30)->withQueryString()]);
    }

    public function show(ForumTopic $topic)
    {
        return view('forum.show', ['t' => $topic->load('contact'), 'posts' => $topic->posts()->orderBy('id')->get()]);
    }

    public function reply(Request $r, ForumTopic $topic)
    {
        $d = $r->validate(['body' => 'required|string|max:8000']);
        ForumPost::create(['forum_topic_id' => $topic->id, 'user_id' => $r->user()->id, 'author' => $r->user()->name, 'body' => $d['body'], 'status' => 'open']);
        if ($topic->status === 'pending') {
            $topic->update(['status' => 'open']);
        }
        $topic->recount();

        return $this->done('Balasan tampil di forum');
    }

    public function act(Request $r, ForumTopic $topic)
    {
        $d = $r->validate(['do' => 'required|in:open,close,hide,pin,answer,post_open,post_hide,delete', 'post' => 'nullable|integer']);
        $p = isset($d['post']) ? $topic->posts()->findOrFail($d['post']) : null;
        switch ($d['do']) {
            case 'open': $topic->update(['status' => 'open']);
                break;
            case 'close': $topic->update(['status' => 'closed']);
                break;
            case 'hide': $topic->update(['status' => 'hidden']);
                break;
            case 'pin': $topic->update(['is_pinned' => ! $topic->is_pinned]);
                break;
            case 'answer': $topic->update(['answer_id' => $topic->answer_id === $p?->id ? null : $p?->id]);
                break;
            case 'post_open': $p?->update(['status' => 'open']);
                break;
            case 'post_hide': $p?->update(['status' => 'hidden']);
                break;
            case 'delete':
                Audit::log('hapus', $topic, 'Menghapus topik forum '.$topic->title);
                $topic->delete();

                return redirect()->route('forum.index')->with('ok', 'Topik dihapus');
        }
        $topic->recount();

        return $this->done('Disimpan');
    }
}
