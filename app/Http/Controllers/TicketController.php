<?php

namespace App\Http\Controllers;

use App\Models\Attachment;
use App\Models\Contact;
use App\Models\Conversation;
use App\Models\Team;
use App\Models\Ticket;
use App\Omni\Media;
use App\Omni\Outbound;
use App\Services\Actions;
use App\Services\Notifier;
use App\Services\Sla;
use App\Services\Tickets;
use App\Support\Audit;
use App\Support\CustomFields;
use App\Support\Tenant;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Mail;

class TicketController extends Controller
{
    public function index(Request $r)
    {
        $u = $r->user();
        $view = $r->query('view', 'open');
        $q = Ticket::with('contact', 'assignee', 'team')->when($r->query('q'), fn ($x, $v) => $x->where(fn ($w) => $w->where('number', 'like', "%{$v}%")->orWhere('subject', 'like', "%{$v}%")->orWhereHas('contact', fn ($c) => $c->search($v))));
        match ($view) {
            'mine' => $q->where('assignee_id', $u->id)->whereNotIn('status', ['resolved', 'closed']), 'unassigned' => $q->whereNull('assignee_id')->whereNotIn('status', ['resolved', 'closed']),
            'late' => $q->whereNotIn('status', ['resolved', 'closed'])->where('resolve_due_at', '<', now()), 'done' => $q->whereIn('status', ['resolved', 'closed']), 'all' => null, default => $q->whereNotIn('status', ['resolved', 'closed']),
        };
        foreach (['category', 'priority', 'status'] as $f) {
            $q->when($r->query($f), fn ($x, $v) => $x->where($f, $v));
        }
        $board = $r->query('tampilan') === 'papan';
        $open = fn () => Ticket::whereNotIn('status', ['resolved', 'closed']);

        return view('tickets.index', ['view' => $view, 'board' => $board, 'rows' => $board ? Ticket::with('contact', 'assignee')->where(fn ($w) => $w->whereNotIn('status', ['resolved', 'closed'])->orWhere('resolved_at', '>', now()->subDays(7)))->orderBy('resolve_due_at')->limit(300)->get() : $q->orderByRaw("case priority when 'urgent' then 0 when 'high' then 1 when 'normal' then 2 else 3 end")->orderBy('resolve_due_at')->latest('id')->paginate(30)->withQueryString(),
            'counts' => ['open' => $open()->count(), 'mine' => $open()->where('assignee_id', $u->id)->count(), 'unassigned' => $open()->whereNull('assignee_id')->count(), 'late' => $open()->where('resolve_due_at', '<', now())->count()], 'people' => $this->people(), 'teams' => Team::pluck('name', 'id'), 'categories' => Tickets::categories(), 'contacts' => Contact::orderBy('name')->limit(1000)->pluck('name', 'id'), 'fields' => CustomFields::of('ticket')]);
    }

    private function rules(bool $new): array
    {
        return ['subject' => ($new ? 'required' : 'sometimes|required').'|string|max:190', 'description' => 'nullable|string|max:20000', 'category' => 'nullable|string|max:100', 'priority' => 'nullable|in:low,normal,high,urgent', 'assignee_id' => ['nullable', $this->member()], 'team_id' => ['nullable', $this->own('teams')], 'contact_id' => ['nullable', $this->own('contacts')], 'parent_id' => ['nullable', $this->own('tickets')], 'custom' => 'nullable|array'];
    }

    public function store(Request $r)
    {
        $d = $r->validate($this->rules(true));
        $d['custom'] = CustomFields::read('ticket', $d['custom'] ?? null);

        return redirect()->route('tickets.show', Tickets::create(array_filter($d, fn ($v) => $v !== null)))->with('ok', 'Tiket dibuat');
    }

    public function show(Ticket $ticket)
    {
        $ticket->load('contact', 'conversation.channel', 'assignee', 'team', 'order', 'parent', 'children', 'comments.user', 'slaPolicy', 'tasks', 'tags');

        return view('tickets.show', ['t' => $ticket, 'files' => Attachment::where('attachable_type', 'ticket')->where('attachable_id', $ticket->id)->with('user')->latest('id')->get(), 'people' => $this->people(), 'teams' => Team::pluck('name', 'id'), 'categories' => Tickets::categories(), 'fields' => CustomFields::of('ticket'), 'others' => Ticket::where('id', '!=', $ticket->id)->whereNull('parent_id')->latest('id')->limit(200)->get()->mapWithKeys(fn ($x) => [$x->id => $x->number.' '.$x->subject])]);
    }

    public function update(Request $r, Ticket $ticket)
    {
        if ($r->expectsJson() || $r->has('status')) {
            $s = $r->validate(['status' => 'required|in:'.implode(',', array_keys(Ticket::STATUSES))])['status'];
            Tickets::setStatus($ticket, $s);

            return $this->done('Status tiket: '.Ticket::STATUSES[$s]);
        }
        $d = $r->validate($this->rules(false) + ['minutes_spent' => 'nullable|integer|min:0', 'tags' => 'nullable|string|max:500']);
        abort_if(($d['parent_id'] ?? null) == $ticket->id, 422, 'Tiket tidak bisa menjadi induk dirinya sendiri.');
        $before = [$ticket->assignee_id, $ticket->priority];
        $d['custom'] = CustomFields::read('ticket', $d['custom'] ?? null, $ticket->custom);
        $ticket->fill(collect($d)->except('tags')->all());
        $ticket->minutes_spent ??= 0;
        if ($ticket->priority !== $before[1]) {
            Sla::applyToTicket($ticket);
        }
        $ticket->save();
        if ($r->has('tags')) {
            $ticket->syncTagNames(explode(',', (string) $d['tags']));
        }
        if ($ticket->assignee_id && $ticket->assignee_id !== $before[0] && $ticket->assignee_id !== $r->user()->id) {
            Notifier::send($ticket->assignee_id, 'Tiket '.$ticket->number.' untuk Anda', $ticket->subject, route('tickets.show', $ticket));
        }

        return $this->done('Tiket disimpan');
    }

    public function reply(Request $r, Ticket $ticket)
    {
        $d = $r->validate(['body' => 'required|string|max:20000', 'is_internal' => 'boolean', 'file' => 'nullable|file|max:25600', 'status' => 'nullable|in:'.implode(',', array_keys(Ticket::STATUSES))]);
        $internal = (bool) ($d['is_internal'] ?? false);
        $files = $r->hasFile('file') ? [Media::upload($r->file('file'), Tenant::id())] : null;
        $ticket->comments()->create(['user_id' => $r->user()->id, 'is_internal' => $internal, 'body' => $d['body'], 'attachments' => $files]);
        $note = 'Catatan disimpan';
        if (! $internal) {
            $ticket->update(['first_response_at' => $ticket->first_response_at ?? now()] + (in_array($ticket->status, ['open', 'progress'], true) && empty($d['status']) ? ['status' => 'waiting'] : []));
            $note = $this->deliver($ticket, $d['body'], $files, $r->user());
        }
        if (! empty($d['status'])) {
            Tickets::setStatus($ticket->fresh(), $d['status']);
        }

        return $this->done($note);
    }

    /** Kirim balasan tiket ke pelanggan lewat chat asalnya, atau lewat email. */
    private function deliver(Ticket $t, string $body, ?array $files, $user): string
    {
        $c = $t->conversation;
        if (! $c && $t->contact && ($ch = Actions::defaultChannel($t->contact))) {
            $c = Outbound::conversationFor($t->contact, $ch);
        }
        $link = route('public.ticket', $t->token);
        if ($c) {
            Outbound::send($c, ['body' => "[{$t->number}] {$body}\n\nLihat tiket: {$link}", 'attachments' => $files ?? []], ['user_id' => $user->id]);

            return 'Balasan dikirim lewat '.$c->channel->name;
        }
        if ($t->contact?->email) {
            try {
                Mail::raw($body."\n\nLihat tiket: ".$link, fn ($m) => $m->to($t->contact->email)->subject("[{$t->number}] {$t->subject}"));

                return 'Balasan dikirim lewat email';
            } catch (\Throwable $e) {
                report($e);

                return 'Balasan tersimpan, tetapi emailnya gagal dikirim. Bagikan tautan tiket ke pelanggan.';
            }
        }

        return 'Balasan tersimpan. Kontak ini belum punya kanal, jadi bagikan tautan tiketnya.';
    }

    public function bulk(Request $r)
    {
        $d = $r->validate(['ids' => 'required|array|max:200', 'ids.*' => 'integer', 'type' => 'required|in:status,assign,priority', 'value' => 'required|string|max:40']);
        $rows = Ticket::whereIn('id', $d['ids'])->get();
        foreach ($rows as $t) {
            match ($d['type']) {
                'status' => isset(Ticket::STATUSES[$d['value']]) ? Tickets::setStatus($t, $d['value']) : null, 'assign' => $this->people()->has((int) $d['value']) ? $t->update(['assignee_id' => (int) $d['value']]) : null, 'priority' => isset(Conversation::PRIORITIES[$d['value']]) ? $t->update(['priority' => $d['value']]) : null,
            };
        }

        return $this->done($rows->count().' tiket diperbarui');
    }

    public function destroy(Ticket $ticket)
    {
        Audit::log('hapus', $ticket, 'Menghapus tiket '.$ticket->number);
        $ticket->delete();

        return redirect()->route('tickets.index')->with('ok', 'Tiket dihapus');
    }
}
