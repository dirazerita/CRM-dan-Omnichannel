<?php

namespace App\Http\Controllers;

use App\Models\AutomationLog;
use App\Models\AutomationRule;
use App\Services\EventBus;
use App\Support\Meta;
use Illuminate\Http\Request;

class AutomationController extends Controller
{
    /** Contoh siap pakai, tinggal disesuaikan. */
    public const RECIPES = [
        ['Balas komentar yang menanyakan harga', 'comment.received', [['field' => 'message', 'op' => 'contains', 'value' => 'harga, berapa, info, minat']], [['type' => 'private_reply', 'value' => 'Halo {{nama_depan}}, terima kasih sudah tertarik. Detail dan harganya kami kirim di sini ya.']]],
        ['Komplain langsung naik prioritas', 'message.received', [['field' => 'sentiment', 'op' => 'is', 'value' => 'negatif']], [['type' => 'set_priority', 'value' => 'urgent'], ['type' => 'notify_managers', 'value' => 'Pelanggan kecewa: {{nama}}']]],
        ['Terima kasih setelah pesanan lunas', 'order.paid', [], [['type' => 'send_message', 'value' => 'Terima kasih {{nama_depan}}, pembayarannya sudah kami terima. Pesanan segera kami siapkan.'], ['type' => 'add_tag', 'value' => 'Pembeli']]],
        ['Nilai survei rendah jadi tiket', 'survey.answered', [['field' => 'survey_score', 'op' => 'lte', 'value' => '2']], [['type' => 'create_ticket', 'value' => 'Pelanggan memberi nilai rendah: {{nama}}']]],
        ['Lead formulir masuk pipeline', 'form.submitted', [], [['type' => 'create_deal', 'value' => 'Lead {{nama}}'], ['type' => 'auto_assign', 'value' => '']]],
    ];

    public function index()
    {
        return view('automation.index', ['rows' => AutomationRule::orderByDesc('is_active')->orderBy('name')->get(), 'logs' => AutomationLog::with('rule', 'contact')->latest('id')->limit(20)->get(), 'events' => EventBus::EVENTS]);
    }

    public function edit(Request $r, ?AutomationRule $rule = null)
    {
        $a = $rule?->exists ? $rule : null;
        $c = ! $a && $r->has('contoh') ? (self::RECIPES[(int) $r->query('contoh')] ?? null) : null;

        return view('automation.edit', ['a' => $a, 'meta' => Meta::automation(), 'events' => EventBus::EVENTS, 'data' => ['name' => $a->name ?? $c[0] ?? '', 'event' => $a->event ?? $c[1] ?? 'message.received', 'conditions' => $a->conditions ?? $c[2] ?? [], 'actions' => $a->actions ?? $c[3] ?? [], 'match' => $a->match ?? 'all'], 'logs' => $a ? $a->logs()->with('contact')->latest('id')->limit(20)->get() : collect()]);
    }

    public function save(Request $r, ?AutomationRule $rule = null)
    {
        $d = $r->validate(['name' => 'required|string|max:190', 'event' => 'required|in:'.implode(',', array_keys(EventBus::EVENTS)), 'match' => 'nullable|in:all,any', 'conditions' => 'nullable|array|max:20', 'actions' => 'required|array|min:1|max:20', 'delay_minutes' => 'nullable|integer|between:0,43200', 'once_per_contact' => 'boolean', 'is_active' => 'boolean'], ['actions.required' => 'Tambahkan minimal satu aksi.']);
        $d['conditions'] = Meta::cleanRules($d['conditions'] ?? []);
        $d['actions'] = Meta::cleanActions($d['actions']);
        abort_unless($d['actions'], 422, 'Tambahkan minimal satu aksi.');
        $d['match'] ??= 'all';
        $d['delay_minutes'] ??= 0;
        ($rule?->exists ? $rule : new AutomationRule)->fill($d)->save();

        return redirect()->route('automation.index')->with('ok', 'Otomasi disimpan');
    }

    public function toggle(AutomationRule $rule)
    {
        $rule->update(['is_active' => ! $rule->is_active]);

        return $this->done($rule->is_active ? 'Otomasi dinyalakan' : 'Otomasi dimatikan');
    }

    public function destroy(AutomationRule $rule)
    {
        $rule->delete();

        return redirect()->route('automation.index')->with('ok', 'Otomasi dihapus');
    }
}
