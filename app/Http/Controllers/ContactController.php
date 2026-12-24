<?php

namespace App\Http\Controllers;

use App\Models\Attachment;
use App\Models\Channel;
use App\Models\Company;
use App\Models\Contact;
use App\Models\Conversation;
use App\Models\CustomField;
use App\Models\Deal;
use App\Models\LifecycleStage;
use App\Models\Note;
use App\Models\Segment;
use App\Models\Sequence;
use App\Models\Survey;
use App\Models\Tag;
use App\Models\Ticket;
use App\Omni\Media;
use App\Services\Actions;
use App\Services\EventBus;
use App\Services\RepeatSales;
use App\Services\Timelines;
use App\Support\Audit;
use App\Support\ContactFilter;
use App\Support\CustomFields;
use App\Support\Meta;
use App\Support\Phone;
use App\Support\Tenant;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class ContactController extends Controller
{
    private function query(Request $r)
    {
        $q = Contact::where('is_group', false)->search($r->query('q'));
        if ($seg = $r->integer('segment')) {
            $s = Segment::find($seg);
            $s && ContactFilter::apply($q, $s->rules ?? [], $s->match);
        }

        return $q->when($r->query('stage'), fn ($x, $v) => $x->where('lifecycle_stage_id', $v))->when($r->query('owner'), fn ($x, $v) => $x->where('owner_id', $v))->when($r->query('source'), fn ($x, $v) => $x->where('source', $v))
            ->when($r->query('tag'), fn ($x, $v) => $x->whereHas('tags', fn ($t) => $t->where('tags.id', $v)));
    }

    public function index(Request $r)
    {
        $sort = ['baru' => ['id', 'desc'], 'nama' => ['name', 'asc'], 'skor' => ['score', 'desc'], 'belanja' => ['orders_total', 'desc'], 'aktif' => ['last_inbound_at', 'desc']][$r->query('sort', 'baru')] ?? ['id', 'desc'];

        return view('contacts.index', [
            'rows' => $this->query($r)->with('stage', 'owner', 'company', 'tags', 'identities')->orderBy(...$sort)->paginate(30)->withQueryString(), 'stages' => LifecycleStage::orderBy('position')->withCount('contacts')->get(), 'segments' => Segment::orderBy('name')->get(),
            'tags' => Tag::orderBy('name')->pluck('name', 'id'), 'people' => $this->people(), 'sources' => Contact::whereNotNull('source')->distinct()->orderBy('source')->pluck('source', 'source'), 'fields' => CustomFields::of('contact'), 'sequences' => Sequence::where('is_active', true)->pluck('name', 'id'),
        ]);
    }

    private function data(Request $r, ?Contact $c = null): array
    {
        $d = $r->validate(['name' => 'required|string|max:150', 'phone' => 'nullable|string|max:30', 'email' => 'nullable|email|max:190', 'company_name' => 'nullable|string|max:150', 'job_title' => 'nullable|string|max:100', 'gender' => 'nullable|in:L,P', 'birthday' => 'nullable|date', 'city' => 'nullable|string|max:100', 'province' => 'nullable|string|max:100', 'postal_code' => 'nullable|string|max:10', 'address' => 'nullable|string|max:1000', 'map_point' => 'nullable|string|max:1000', 'source' => 'nullable|string|max:60', 'owner_id' => ['nullable', $this->member()], 'lifecycle_stage_id' => ['nullable', $this->own('lifecycle_stages')], 'tags' => 'nullable|string|max:500', 'custom' => 'nullable|array']);
        if (! izin('contacts.reveal') && $c) {
            unset($d['phone'], $d['email']);
        }
        if (array_key_exists('map_point', $d)) {
            $g = \App\Support\Geo::parse($d['map_point']);
            if (filled($d['map_point']) && ! $g) {
                throw \Illuminate\Validation\ValidationException::withMessages(['map_point' => 'Titik peta belum terbaca. Contoh: -6.2088, 106.8456']);
            }
            [$d['lat'], $d['lng']] = $g ?? [null, null];
            unset($d['map_point']);
        }
        $phone = Phone::normalize($d['phone'] ?? null);
        $dup = Contact::where('id', '!=', $c?->id ?? 0)->where(fn ($q) => $q->when($phone, fn ($x) => $x->orWhere('phone', $phone))->when($d['email'] ?? null, fn ($x, $v) => $x->orWhere('email', mb_strtolower($v))))->first();
        if (($phone || ! empty($d['email'])) && $dup) {
            throw \Illuminate\Validation\ValidationException::withMessages(['phone' => 'Nomor atau email ini sudah dipakai kontak '.$dup->name.'.']);
        }
        if (array_key_exists('company_name', $d)) {
            $d['company_id'] = trim((string) $d['company_name']) === '' ? null : Company::firstOrCreate(['name' => trim($d['company_name'])], ['owner_id' => $r->user()->id])->id;
        }
        $d['custom'] = CustomFields::read('contact', $d['custom'] ?? null, $c?->custom);

        return $d;
    }

    public function store(Request $r)
    {
        $d = $this->data($r);
        \App\Support\Quota::check('contacts');
        $c = Contact::create(collect($d)->except('tags', 'company_name')->all() + ['source' => 'manual', 'owner_id' => $r->user()->id]);
        $c->syncTagNames(explode(',', (string) ($d['tags'] ?? '')));
        EventBus::fire('contact.created', ['contact' => $c->fresh()]);

        return redirect()->route('contacts.show', $c)->with('ok', 'Kontak ditambahkan');
    }

    public function show(Request $r, Contact $contact)
    {
        $contact->load('company', 'stage', 'owner', 'tier', 'tags', 'identities.channel');
        $u = $r->user();

        return view('contacts.show', [
            'c' => $contact, 'timeline' => $contact->timeline()->with('user')->latest('id')->limit(60)->get(), 'notes' => Note::where('notable_type', 'contact')->where('notable_id', $contact->id)->with('user')->orderByDesc('is_pinned')->latest('id')->get(),
            'files' => Attachment::where('attachable_type', 'contact')->where('attachable_id', $contact->id)->with('user')->latest('id')->get(), 'chats' => izin('inbox.view') ? Conversation::visibleTo($u)->where('contact_id', $contact->id)->with('channel')->latest('last_message_at')->limit(10)->get() : collect(),
            'deals' => izin('deals.view') ? $contact->deals()->with('stage')->latest('id')->get() : collect(), 'tickets' => izin('tickets.view') ? $contact->tickets()->latest('id')->limit(10)->get() : collect(), 'orders' => izin('commerce.view') ? $contact->orders()->latest('id')->limit(10)->get() : collect(),
            'tasks' => $contact->tasks()->whereNull('done_at')->orderBy('due_at')->get(), 'bookings' => izin('commerce.view') ? $contact->bookings()->with('service')->latest('starts_at')->limit(5)->get() : collect(), 'points' => \App\Models\LoyaltyTransaction::where('contact_id', $contact->id)->latest('id')->limit(10)->get(),
            'stages' => LifecycleStage::orderBy('position')->get(), 'people' => $this->people(), 'fields' => CustomFields::of('contact'), 'companies' => Company::orderBy('name')->limit(500)->pluck('name'), 'sequences' => Sequence::where('is_active', true)->pluck('name', 'id'), 'surveys' => Survey::where('is_active', true)->pluck('name', 'id'),
            'enrolled' => \App\Models\SequenceEnrollment::where('contact_id', $contact->id)->with('sequence')->latest('id')->limit(5)->get(), 'channels' => Channel::where('type', '!=', 'webchat')->where('is_active', true)->get(),
        ]);
    }

    public function update(Request $r, Contact $contact)
    {
        $d = $this->data($r, $contact);
        $stage = $d['lifecycle_stage_id'] ?? null;
        $contact->fill(collect($d)->except('tags', 'company_name', 'lifecycle_stage_id')->all());
        $dirty = array_diff(array_keys($contact->getDirty()), ['updated_at']);
        $contact->save();
        if ($r->has('tags')) {
            $contact->syncTagNames(explode(',', (string) $d['tags']));
        }
        if ($r->has('lifecycle_stage_id') && $stage) {
            Actions::setLifecycle($contact, (int) $stage);
        }
        if ($dirty) {
            Audit::log('contact.update', $contact, 'Mengubah '.$contact->name, array_fill_keys($dirty, 'diubah'));
        }

        return $this->done('Kontak disimpan');
    }

    public function act(Request $r, Contact $contact)
    {
        $v = $r->input('value');
        $t = match ($r->input('type')) {
            'sequence' => Actions::run('start_sequence', $v, ['contact' => $contact]),
            'stop_sequences' => Actions::run('stop_sequences', null, ['contact' => $contact]),
            'survey' => Actions::run('send_survey', $v, ['contact' => $contact]),
            'points' => (function () use ($contact, $r) {
                $n = (int) $r->validate(['value' => 'required|integer|between:-100000,100000'])['value'];
                abort_if($contact->points + $n < 0, 422, 'Poin tidak boleh kurang dari nol.');
                \App\Services\Loyalty::add($contact, $n, mb_substr((string) $r->input('why'), 0, 150) ?: 'Diubah oleh '.$r->user()->name);

                return 'Poin diperbarui';
            })(),
            'optout' => (function () use ($contact) {
                $contact->update(['opted_out_at' => $contact->opted_out_at ? null : now()]);

                return $contact->opted_out_at ? 'Tidak akan menerima promosi lagi' : 'Bisa menerima promosi lagi';
            })(),
            'block' => (function () use ($contact) {
                $contact->update(['blocked_at' => $contact->blocked_at ? null : now()]);

                return $contact->blocked_at ? 'Kontak diblokir' : 'Blokir dibuka';
            })(),
            default => abort(422),
        };

        return $this->done($t);
    }

    /** Hapus kontak berikut chat dan riwayatnya, untuk permintaan hapus data pribadi. */
    public function destroy(Contact $contact)
    {
        Audit::log('contact.delete', null, 'Menghapus kontak #'.$contact->id.' beserta riwayat chatnya');
        $this->purge($contact);

        return redirect()->route('contacts.index')->with('ok', 'Kontak dihapus');
    }

    private function purge(Contact $c): void
    {
        foreach ($c->conversations()->with('messages:id,conversation_id,attachments')->get() as $x) {
            $x->messages->flatMap(fn ($m) => $m->attachments ?? [])->pluck('path')->filter()->each(fn ($p) => Storage::disk('public')->delete($p));
        }
        Note::where('notable_type', 'contact')->where('notable_id', $c->id)->delete();
        DB::table('taggables')->where('taggable_type', 'contact')->where('taggable_id', $c->id)->delete();
        $c->timeline()->delete();
        $c->delete();
    }

    public function bulk(Request $r)
    {
        $d = $r->validate(['ids' => 'required|array|max:500', 'ids.*' => 'integer', 'type' => 'required|in:tag,untag,owner,stage,sequence,delete', 'value' => 'nullable|string|max:100']);
        $rows = Contact::whereIn('id', $d['ids'])->get();
        abort_if($d['type'] === 'delete' && ! izin('contacts.delete'), 403);
        foreach ($rows as $c) {
            match ($d['type']) {
                'tag' => Actions::run('add_tag', (string) $d['value'], ['contact' => $c]), 'untag' => $c->removeTag((string) $d['value']),
                'owner' => $c->update(['owner_id' => $this->people()->has((int) $d['value']) ? (int) $d['value'] : null]), 'stage' => Actions::setLifecycle($c, (int) $d['value']),
                'sequence' => Actions::run('start_sequence', $d['value'], ['contact' => $c]), 'delete' => $this->purge($c),
            };
        }
        if ($d['type'] === 'delete') {
            Audit::log('contact.delete', null, 'Menghapus '.$rows->count().' kontak sekaligus');
        }

        return $this->done($rows->count().' kontak diperbarui');
    }

    // ------------------------------------------------ impor & ekspor

    public function export(Request $r)
    {
        Audit::log('contact.export', null, 'Mengekspor kontak');
        $f = CustomFields::of('contact');
        $show = izin('contacts.reveal');

        return $this->csv('kontak', ['Nama', 'Nomor HP', 'Email', 'Perusahaan', 'Kota', 'Alamat', 'Sumber', 'Tahap', 'Pemilik', 'Label', 'Skor', 'Poin', 'Jumlah pesanan', 'Total belanja', 'Dibuat', ...$f->pluck('label')], $this->query($r)->with('stage', 'owner', 'company', 'tags')->lazyById(300)
            ->map(fn ($c) => [$c->name, $show ? $c->phone : $c->shownPhone(), $show ? $c->email : $c->shownEmail(), $c->company?->name, $c->city, $c->address, $c->source, $c->stage?->name, $c->owner?->name, $c->tags->pluck('name')->implode(', '), $c->score, $c->points, $c->orders_count, $c->orders_total, waktu($c->created_at, 'Y-m-d'), ...$f->map(fn ($x) => $c->custom[$x->key] ?? '')]));
    }

    private const TARGETS = ['name' => 'Nama', 'phone' => 'Nomor HP', 'email' => 'Email', 'company' => 'Perusahaan', 'job_title' => 'Jabatan', 'city' => 'Kota', 'province' => 'Provinsi', 'address' => 'Alamat', 'birthday' => 'Tanggal lahir', 'source' => 'Sumber', 'tags' => 'Label (pisahkan koma)'];

    public function card(Request $r)
    {
        $f = $r->validate(['photo' => 'required|image|mimes:jpg,jpeg,png,webp|max:8192'])['photo'];
        abort_unless(\App\Ai\Llm::ready(), 422, 'Pemindai kartu nama memakai AI. Isi dulu kunci AI di menu Agen AI.');

        return \App\Ai\Assist::readCard($f->getRealPath(), $f->getMimeType());
    }

    public function importForm()
    {
        return view('contacts.import', ['targets' => self::TARGETS + CustomFields::of('contact')->mapWithKeys(fn ($f) => ['custom.'.$f->key => $f->label])->all()]);
    }

    public function import(Request $r)
    {
        // Berkas dibaca dan dipetakan di browser, lalu dikirim per potongan sebagai JSON.
        $d = $r->validate(['rows' => 'required|array|max:200', 'rows.*' => 'array', 'tag' => 'nullable|string|max:60', 'update' => 'boolean']);
        \App\Support\Quota::check('contacts', count($d['rows']));
        $new = $up = $skip = 0;
        $errors = [];
        $keys = CustomField::where('entity', 'contact')->pluck('key')->all();
        foreach ($d['rows'] as $i => $x) {
            $v = fn ($k, $max = 190) => isset($x[$k]) && is_scalar($x[$k]) && trim((string) $x[$k]) !== '' ? mb_substr(trim((string) $x[$k]), 0, $max) : null;
            $phone = Phone::normalize($v('phone'));
            $email = $v('email') ? mb_strtolower($v('email')) : null;
            if ($email && ! filter_var($email, FILTER_VALIDATE_EMAIL)) {
                $errors[] = ['row' => $x['_row'] ?? $i + 1, 'why' => 'Email salah: '.$email];
                $email = null;
            }
            if ($v('phone') && ! $phone) {
                $errors[] = ['row' => $x['_row'] ?? $i + 1, 'why' => 'Nomor salah: '.$v('phone')];
            }
            if (! $v('name') && ! $phone && ! $email) {
                $skip++;

                continue;
            }
            $c = ($phone ? Contact::where('phone', $phone)->first() : null) ?? ($email ? Contact::where('email', $email)->first() : null);
            if ($c && empty($d['update'])) {
                $skip++;

                continue;
            }
            $c ? $up++ : $new++;
            $c ??= new Contact(['source' => 'impor']);
            $bd = null;
            try {
                $bd = $v('birthday') ? \Carbon\Carbon::parse(str_replace('/', '-', $v('birthday')))->toDateString() : null;
            } catch (\Throwable) {
                $errors[] = ['row' => $x['_row'] ?? $i + 1, 'why' => 'Tanggal lahir salah: '.$v('birthday')];
            }
            $c->fill(array_filter(['name' => $v('name', 150) ?? $c->name ?? $phone ?? $email, 'phone' => $phone, 'email' => $email, 'job_title' => $v('job_title'), 'city' => $v('city'), 'province' => $v('province'), 'address' => $v('address', 1000), 'birthday' => $bd, 'source' => $v('source', 60), 'company_id' => $v('company') ? Company::firstOrCreate(['name' => $v('company', 150)])->id : null], fn ($z) => $z !== null));
            $custom = $c->custom ?? [];
            foreach ($keys as $k) {
                if ($v('custom.'.$k)) {
                    $custom[$k] = $v('custom.'.$k, 500);
                }
            }
            $c->custom = $custom ?: null;
            $c->save();
            foreach (array_filter([...explode(',', (string) $v('tags')), $d['tag'] ?? '']) as $t) {
                $c->addTag($t);
            }
        }
        Audit::log('contact.import', null, "Impor kontak: {$new} baru, {$up} diperbarui");

        return ['new' => $new, 'updated' => $up, 'skipped' => $skip, 'errors' => $errors];
    }

    // ------------------------------------------------ data ganda

    public function duplicates()
    {
        $groups = collect();
        foreach (['phone' => 'nomor', 'email' => 'email'] as $col => $why) {
            foreach (Contact::whereNotNull($col)->groupBy($col)->havingRaw('count(*) > 1')->limit(50)->pluck($col) as $v) {
                $groups->push(['why' => $why.' sama', 'rows' => Contact::where($col, $v)->with('identities', 'owner')->orderBy('id')->get()]);
            }
        }
        foreach (Contact::selectRaw('lower(name) n')->groupByRaw('lower(name)')->havingRaw('count(*) > 1')->limit(50)->pluck('n') as $n) {
            $groups->push(['why' => 'nama sama', 'rows' => Contact::whereRaw('lower(name) = ?', [$n])->with('identities', 'owner')->orderBy('id')->get()]);
        }

        return view('contacts.duplicates', ['groups' => $groups->unique(fn ($g) => $g['rows']->pluck('id')->implode('-'))]);
    }

    public function merge(Request $r)
    {
        $d = $r->validate(['keep' => ['required', $this->own('contacts')], 'ids' => 'required|array|max:20', 'ids.*' => 'integer']);
        $keep = Contact::findOrFail($d['keep']);
        $n = 0;
        foreach (Contact::whereIn('id', $d['ids'])->where('id', '!=', $keep->id)->get() as $x) {
            $this->join($keep, $x);
            $n++;
        }

        return $this->done($n.' kontak digabung ke '.$keep->name);
    }

    /** Pindahkan semua riwayat dari $from ke $to, isi data yang kosong, lalu hapus $from. */
    public function join(Contact $to, Contact $from): void
    {
        DB::transaction(function () use ($to, $from) {
            foreach (['conversations', 'contact_identities', 'deals', 'tickets', 'orders', 'tasks', 'bookings', 'timeline', 'quotes', 'calls', 'visits', 'survey_responses', 'loyalty_transactions', 'conversion_events', 'form_submissions', 'widget_visitors', 'sequence_enrollments', 'automation_logs'] as $t) {
                DB::table($t)->where('contact_id', $from->id)->update(['contact_id' => $to->id]);
            }
            Note::where('notable_type', 'contact')->where('notable_id', $from->id)->update(['notable_id' => $to->id]);
            Attachment::where('attachable_type', 'contact')->where('attachable_id', $from->id)->update(['attachable_id' => $to->id]);
            $to->tags()->syncWithoutDetaching($from->tags()->pluck('tags.id'));
            foreach (['phone', 'email', 'company_id', 'job_title', 'birthday', 'city', 'province', 'address', 'owner_id', 'lifecycle_stage_id'] as $f) {
                $to->{$f} = $to->{$f} ?: $from->{$f};
            }
            $to->custom = array_merge($from->custom ?? [], $to->custom ?? []) ?: null;
            $to->score = max($to->score, $from->score);
            $to->points += $from->points;
            $to->orders_count += $from->orders_count;
            $to->orders_total += $from->orders_total;
            $to->opted_out_at = $to->opted_out_at ?? $from->opted_out_at;
            $name = $from->name;
            DB::table('taggables')->where('taggable_type', 'contact')->where('taggable_id', $from->id)->delete();
            // Satu kontak hanya boleh sekali di tiap broadcast; sisanya ikut pindah supaya hitungannya tetap.
            DB::table('campaign_recipients')->where('contact_id', $from->id)->whereNotIn('campaign_id', DB::table('campaign_recipients')->where('contact_id', $to->id)->pluck('campaign_id'))->update(['contact_id' => $to->id]);
            DB::table('campaign_recipients')->where('contact_id', $from->id)->delete();
            $from->delete();
            $to->save();
            Timelines::add($to, 'merge', 'Kontak '.$name.' digabung ke sini');
            Audit::log('contact.merge', $to, 'Menggabung '.$name.' ke '.$to->name);
        });
    }

    // ------------------------------------------------ segmen & belanja lagi

    public function segments(Request $r)
    {
        return view('contacts.segments', ['segments' => Segment::orderBy('name')->get()->map(fn ($s) => $s->setAttribute('total', $s->contactsQuery()->count())), 'edit' => Segment::find($r->integer('ubah')), 'meta' => Meta::segment()]);
    }

    public function saveSegment(Request $r)
    {
        $rules = Meta::cleanRules($r->input('rules'));
        $match = $r->input('match') === 'any' ? 'any' : 'all';
        if ($r->expectsJson()) {
            return ['count' => ContactFilter::apply(Contact::query(), $rules, $match)->count()];
        }
        $d = $r->validate(['name' => 'required|string|max:100', 'description' => 'nullable|string|max:190', 'id' => 'nullable|integer']);
        abort_unless($rules, 422, 'Tambahkan minimal satu syarat.');
        $s = $d['id'] ?? null ? Segment::findOrFail($d['id']) : new Segment;
        $s->fill(['name' => $d['name'], 'description' => $d['description'] ?? null, 'match' => $match, 'rules' => $rules])->save();

        return redirect()->route('contacts.segments')->with('ok', 'Segmen disimpan');
    }

    public function deleteSegment(Segment $segment)
    {
        $segment->delete();

        return redirect()->route('contacts.segments')->with('ok', 'Segmen dihapus');
    }

    public function repeat()
    {
        return view('contacts.repeat', ['rows' => RepeatSales::due(14)]);
    }

    // ------------------------------------------------ catatan & lampiran (kontak, perusahaan, deal, tiket)

    private function subject(string $type, int $id)
    {
        $map = ['contact' => [Contact::class, 'contacts.view'], 'company' => [Company::class, 'contacts.view'], 'deal' => [Deal::class, 'deals.view'], 'ticket' => [Ticket::class, 'tickets.view']];
        abort_unless(isset($map[$type]) && izin($map[$type][1]), 403);

        return $map[$type][0]::findOrFail($id);
    }

    public function note(Request $r, string $type, int $id)
    {
        $m = $this->subject($type, $id);
        $d = $r->validate(['body' => 'required|string|max:10000', 'is_pinned' => 'boolean']);
        Note::create(['notable_type' => $type, 'notable_id' => $m->id, 'user_id' => $r->user()->id, 'body' => $d['body'], 'is_pinned' => $d['is_pinned'] ?? false]);

        return $this->done('Catatan disimpan');
    }

    public function deleteNote(Request $r, Note $note)
    {
        abort_unless($note->user_id === $r->user()->id || izin('settings.manage'), 403, 'Hanya penulis catatan atau admin yang boleh menghapusnya.');
        $note->delete();

        return $this->done('Catatan dihapus');
    }

    public function attach(Request $r, string $type, int $id)
    {
        $m = $this->subject($type, $id);
        if ($del = $r->integer('hapus')) {
            $a = Attachment::where('attachable_type', $type)->where('attachable_id', $m->id)->findOrFail($del);
            Storage::disk('public')->delete($a->path);
            $a->delete();

            return $this->done('Berkas dihapus');
        }
        $r->validate(['file' => 'required|file|max:25600'], ['file.max' => 'Ukuran berkas maksimal 25 MB.']);
        $f = Media::upload($r->file('file'), Tenant::id());
        Attachment::create(['attachable_type' => $type, 'attachable_id' => $m->id, 'user_id' => $r->user()->id] + collect($f)->only('name', 'path', 'mime', 'size')->all());

        return $this->done('Berkas diunggah');
    }
}
