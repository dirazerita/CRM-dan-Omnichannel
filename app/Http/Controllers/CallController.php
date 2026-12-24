<?php

namespace App\Http\Controllers;

use App\Models\Call;
use App\Models\Contact;
use App\Services\Timelines;
use App\Support\Phone;
use App\Support\Tenant;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;

class CallController extends Controller
{
    public function index(Request $r)
    {
        return view('calls.index', ['rows' => Call::with('contact', 'user')->when($r->query('siapa'), fn ($q, $v) => $q->where('user_id', $v))->latest('id')->paginate(30)->withQueryString(), 'contacts' => Contact::whereNotNull('phone')->orderBy('name')->limit(1000)->pluck('name', 'id'), 'people' => $this->people(), 'ready' => self::ready(),
            'today' => Call::where('created_at', '>=', now(tz())->startOfDay()->utc())->get(['duration', 'status'])]);
    }

    private static function ready(): bool
    {
        return Tenant::secret('voice.sid') && Tenant::secret('voice.token') && Tenant::setting('voice.from');
    }

    private function rules(): array
    {
        return ['contact_id' => ['nullable', $this->own('contacts')], 'direction' => 'required|in:in,out', 'minutes' => 'nullable|numeric|min:0|max:600', 'outcome' => 'nullable|string|max:100', 'note' => 'nullable|string|max:3000'];
    }

    public function store(Request $r)
    {
        $d = $r->validate($this->rules());
        $k = Contact::find($d['contact_id'] ?? 0);
        Call::create(['contact_id' => $k?->id, 'phone' => $k?->phone, 'user_id' => $r->user()->id, 'direction' => $d['direction'], 'duration' => (int) round(60 * ($d['minutes'] ?? 0)), 'outcome' => $d['outcome'] ?? null, 'note' => $d['note'] ?? null, 'status' => ($d['minutes'] ?? 0) > 0 ? 'completed' : 'no-answer']);
        Timelines::add($k, 'call', ($d['direction'] === 'in' ? 'Telepon masuk' : 'Telepon keluar').(! empty($d['outcome']) ? ': '.$d['outcome'] : ''), $d['note'] ?? null);

        return $this->done('Panggilan dicatat');
    }

    /** Klik untuk menelepon: Twilio menelepon petugas dulu, lalu menyambungkan ke pelanggan. */
    public function bridge(Request $r)
    {
        $d = $r->validate(['contact_id' => ['required', $this->own('contacts')]]);
        abort_unless(self::ready(), 422, 'Isi dulu akun Twilio Voice di Pengaturan, bagian Telepon.');
        $me = Phone::normalize($r->user()->phone);
        abort_unless($me, 422, 'Isi nomor HP Anda di Profil. Telepon Anda berdering lebih dulu, lalu disambungkan.');
        $k = Contact::findOrFail($d['contact_id']);
        abort_unless($k->phone, 422, 'Kontak ini belum punya nomor.');
        $sid = Tenant::secret('voice.sid');
        $from = Tenant::setting('voice.from');
        try {
            $x = Http::withBasicAuth($sid, Tenant::secret('voice.token'))->timeout(15)->asForm()->post("https://api.twilio.com/2010-04-01/Accounts/{$sid}/Calls.json", ['To' => '+'.$me, 'From' => $from, 'Twiml' => '<Response><Dial callerId="'.e($from).'"'.(Tenant::setting('voice.record') ? ' record="record-from-answer-dual"' : '').'><Number>+'.$k->phone.'</Number></Dial></Response>']);
        } catch (\Throwable $e) {
            report($e);
            abort(422, 'Twilio tidak bisa dihubungi. Coba lagi.');
        }
        abort_unless($x->successful(), 422, 'Twilio menolak: '.($x->json('message') ?: 'kode '.$x->status()));
        Call::create(['contact_id' => $k->id, 'phone' => $k->phone, 'user_id' => $r->user()->id, 'direction' => 'out', 'provider' => 'twilio', 'external_id' => $x->json('sid'), 'status' => 'ringing']);

        return $this->done('Angkat telepon Anda, lalu tunggu disambungkan ke '.$k->name);
    }

    public function update(Request $r, Call $call)
    {
        abort_unless($call->user_id === $r->user()->id || izin('reports.view'), 403);
        $d = $r->validate($this->rules());
        $call->update(['duration' => (int) round(60 * ($d['minutes'] ?? 0)), 'outcome' => $d['outcome'] ?? null, 'note' => $d['note'] ?? null, 'direction' => $d['direction'], 'status' => ($d['minutes'] ?? 0) > 0 ? 'completed' : 'no-answer']);

        return $this->done('Panggilan disimpan');
    }
}
