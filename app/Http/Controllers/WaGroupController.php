<?php

namespace App\Http\Controllers;

use App\Models\Channel;
use App\Models\WaGroup;
use App\Omni\WaGroups;
use Illuminate\Http\Request;

class WaGroupController extends Controller
{
    public function index()
    {
        return view('wa-groups.index', ['rows' => WaGroup::with('channel', 'contact')->where('status', '!=', 'deleted')->latest('id')->get(), 'channels' => Channel::where('type', 'whatsapp')->where('is_active', true)->pluck('name', 'id')]);
    }

    public function store(Request $r)
    {
        $d = $r->validate(['channel_id' => ['required', $this->own('channels')], 'subject' => 'required|string|max:128', 'description' => 'nullable|string|max:2048', 'approval' => 'boolean'], attributes: ['channel_id' => 'nomor WhatsApp', 'subject' => 'nama grup']);
        $ch = Channel::where('type', 'whatsapp')->findOrFail($d['channel_id']);
        try {
            WaGroups::create($ch, trim($d['subject']), $d['description'] ?? null, $r->boolean('approval'));
        } catch (\Throwable $e) {
            report($e);

            return back()->with('gagal', 'Grup belum bisa dibuat. '.$e->getMessage());
        }

        return $this->done($ch->is_demo ? 'Grup contoh dibuat. Tidak ada grup sungguhan di WhatsApp.' : 'Permintaan dikirim. Tautan undangan muncul setelah Meta selesai membuatnya.');
    }

    public function act(Request $r, WaGroup $group)
    {
        $d = $r->validate(['type' => 'required|in:link,kick,delete', 'user' => 'nullable|required_if:type,kick|string|max:60']);
        try {
            match ($d['type']) {
                'link' => WaGroups::resetLink($group), 'kick' => WaGroups::kick($group, $d['user']), 'delete' => WaGroups::delete($group),
            };
        } catch (\Throwable $e) {
            report($e);

            return back()->with('gagal', $e->getMessage());
        }

        return $this->done(['link' => 'Tautan undangan diganti', 'kick' => 'Anggota dikeluarkan', 'delete' => 'Grup dihapus'][$d['type']]);
    }

    public function open(WaGroup $group)
    {
        abort_unless($group->external_id, 422, 'Grup ini belum selesai dibuat.');

        return redirect()->route('inbox', ['c' => WaGroups::conversation($group)->id]);
    }
}
