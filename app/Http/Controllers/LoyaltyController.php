<?php

namespace App\Http\Controllers;

use App\Models\Contact;
use App\Models\LoyaltyTier;
use App\Models\LoyaltyTransaction;
use App\Models\Reward;
use App\Services\Loyalty;
use App\Support\Tenant;
use Illuminate\Http\Request;

class LoyaltyController extends Controller
{
    public function index()
    {
        return view('loyalty.index', ['tiers' => LoyaltyTier::withCount('contacts')->orderBy('min_spend')->get(), 'rewards' => Reward::orderBy('points')->get(), 'tx' => LoyaltyTransaction::with('contact')->latest('id')->limit(25)->get(), 'top' => Contact::with('tier')->where('points', '>', 0)->orderByDesc('points')->limit(10)->get(), 'members' => Contact::where('points', '>', 0)->count(), 'points' => (int) Contact::sum('points'), 'contacts' => Contact::where('points', '>', 0)->orderBy('name')->limit(2000)->get()->mapWithKeys(fn ($c) => [$c->id => $c->name.' ('.angka($c->points).' poin)'])]);
    }

    public function save(Request $r)
    {
        $d = $r->validate(['on' => 'boolean', 'rupiah_per_point' => 'required|integer|min:1', 'point_value' => 'required|integer|min:0']);
        Tenant::get()->putSettings(['loyalty.on' => $r->boolean('on'), 'loyalty.rupiah_per_point' => $d['rupiah_per_point'], 'loyalty.point_value' => $d['point_value']]);

        return $this->done('Aturan poin disimpan');
    }

    public function redeem(Request $r)
    {
        $d = $r->validate(['contact_id' => ['required', $this->own('contacts')], 'reward_id' => ['nullable', $this->own('rewards')], 'points' => 'nullable|integer|between:-100000,100000', 'why' => 'nullable|string|max:190']);
        $c = Contact::find($d['contact_id']);
        if (! empty($d['reward_id'])) {
            try {
                Loyalty::redeem($c, Reward::find($d['reward_id']));
            } catch (\RuntimeException $e) {
                return back()->with('gagal', $e->getMessage());
            }

            return $this->done('Hadiah ditukar');
        }
        abort_unless($d['points'] ?? 0, 422, 'Pilih hadiah atau isi jumlah poin.');
        abort_if($c->points + $d['points'] < 0, 422, 'Poin pelanggan tidak cukup.');
        Loyalty::add($c, $d['points'], $d['why'] ?? 'Penyesuaian oleh '.$r->user()->name);

        return $this->done('Poin diperbarui');
    }
}
