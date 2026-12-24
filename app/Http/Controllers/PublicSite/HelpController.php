<?php

namespace App\Http\Controllers\PublicSite;

use App\Models\KbArticle;
use App\Models\KbCategory;
use App\Models\Ticket;
use App\Omni\Media;
use App\Services\Notifier;
use App\Services\Tickets;
use App\Services\Visitors;
use App\Support\Tenant;
use Illuminate\Http\Request;

class HelpController extends PublicController
{
    private function articles()
    {
        return KbArticle::where('status', 'published')->where('is_internal', false);
    }

    public function index(Request $r, string $slug)
    {
        $w = $this->shop($slug);
        $q = trim((string) $r->query('q'));
        $words = array_filter(explode(' ', $q));

        return view('public.help', ['ws' => $w, 'q' => $q, 'found' => $q !== '' ? $this->articles()->where(function ($x) use ($words) {
            foreach (array_slice($words, 0, 6) as $k) {
                $x->where(fn ($y) => $y->where('title', 'like', "%{$k}%")->orWhere('body', 'like', "%{$k}%"));
            }
        })->limit(20)->get() : null, 'cats' => KbCategory::orderBy('position')->with(['articles' => fn ($x) => $x->where('status', 'published')->where('is_internal', false)->orderBy('title')])->get()->filter(fn ($c) => $c->articles->isNotEmpty()), 'loose' => $this->articles()->whereNull('kb_category_id')->orderBy('title')->get()]);
    }

    public function article(string $slug, string $article)
    {
        $w = $this->shop($slug);
        $a = $this->articles()->where('slug', $article)->with('category')->firstOrFail();
        $a->timestamps = false;
        $a->increment('views');

        return view('public.article', ['ws' => $w, 'a' => $a, 'more' => $this->articles()->where('kb_category_id', $a->kb_category_id)->where('id', '!=', $a->id)->limit(5)->get()]);
    }

    public function feedback(Request $r, string $slug, string $article)
    {
        $this->shop($slug);
        $a = $this->articles()->where('slug', $article)->firstOrFail();
        $a->timestamps = false;
        $key = 'nilai-artikel-'.$a->id;
        if (! session($key)) {
            $a->increment($r->boolean('helpful') ? 'helpful' : 'unhelpful');
            session([$key => true]);
        }

        return back()->with('ok', 'Terima kasih atas penilaiannya.');
    }

    public function ticketForm(string $slug)
    {
        return view('public.ticket-form', ['ws' => $this->shop($slug), 'categories' => Tickets::categories()]);
    }

    public function ticketStore(Request $r, string $slug)
    {
        $this->shop($slug);
        if (filled($r->input('situs_web'))) {
            return back();
        }
        $d = $r->validate(['name' => 'required|string|max:120', 'email' => 'required_without:phone|nullable|email|max:190', 'phone' => 'required_without:email|nullable|string|max:30', 'category' => 'nullable|string|max:100', 'subject' => 'required|string|max:190', 'description' => 'required|string|max:10000'], ['email.required_without' => 'Isi email atau nomor HP supaya kami bisa membalas.', 'phone.required_without' => 'Isi email atau nomor HP supaya kami bisa membalas.'], ['name' => 'nama', 'subject' => 'judul', 'description' => 'keterangan']);
        $t = Tickets::create(['subject' => $d['subject'], 'description' => $d['description'], 'category' => in_array($d['category'] ?? '', Tickets::categories(), true) ? $d['category'] : null, 'contact_id' => Visitors::contact($d['name'], $d['phone'] ?? null, $d['email'] ?? null, 'tiket')->id, 'source' => 'portal']);
        Notifier::managers('Tiket baru '.$t->number, $t->subject, route('tickets.show', $t));

        return redirect()->route('public.ticket', $t->token)->with('ok', 'Tiket sudah kami terima. Simpan alamat halaman ini untuk melihat balasannya.');
    }

    public function ticket(string $token)
    {
        $t = $this->find(Ticket::class, $token);

        return view('public.ticket', ['ws' => Tenant::get(), 't' => $t, 'comments' => $t->comments()->where('is_internal', false)->with('user')->orderBy('id')->get()]);
    }

    public function ticketReply(Request $r, string $token)
    {
        $t = $this->find(Ticket::class, $token);
        abort_if($t->status === 'closed', 422, 'Tiket ini sudah ditutup. Buat tiket baru bila masih ada masalah.');
        $d = $r->validate(['body' => 'required|string|max:10000', 'file' => 'nullable|file|mimes:jpg,jpeg,png,webp,pdf|max:8192'], [], ['body' => 'pesan', 'file' => 'berkas']);
        $t->comments()->create(['from_customer' => true, 'body' => $d['body'], 'attachments' => $r->hasFile('file') ? [Media::upload($r->file('file'), $t->workspace_id)] : null]);
        if (in_array($t->status, ['waiting', 'resolved'], true)) {
            $t->update(['status' => 'open', 'resolved_at' => null]);
        }
        $t->assignee_id ? Notifier::send($t->assignee_id, 'Balasan di '.$t->number, $d['body'], route('tickets.show', $t)) : Notifier::managers('Balasan di '.$t->number, $d['body'], route('tickets.show', $t));

        return back()->with('ok', 'Balasan terkirim.');
    }
}
