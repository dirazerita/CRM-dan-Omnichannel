<?php

namespace App\Http\Controllers\PublicSite;

use App\Models\Quote;
use App\Services\EventBus;
use App\Services\Notifier;
use App\Services\Timelines;
use App\Support\Tenant;
use Illuminate\Http\Request;

class QuoteController extends PublicController
{
    private function quote(string $token): Quote
    {
        $q = $this->find(Quote::class, $token);
        // Draf yang belum dikirim hanya boleh dilihat tim.
        abort_if(in_array($q->status, ['draft', 'approval', 'approved'], true) && ! $this->isTeam($q), 404);

        return $q;
    }

    private function isTeam(Quote $q): bool
    {
        return auth()->check() && Tenant::get()->activeUsers()->where('users.id', auth()->id())->exists();
    }

    public function show(string $token)
    {
        $q = $this->quote($token);
        if (! $this->isTeam($q)) {
            $first = ! $q->viewed_at;
            $q->update(['views' => $q->views + 1, 'viewed_at' => now()] + ($q->status === 'sent' ? ['status' => 'viewed'] : []));
            if ($first && $q->user_id) {
                Notifier::send($q->user_id, 'Penawaran '.$q->number.' dibuka', $q->contact?->name, route('quotes.edit', $q));
            }
        }

        return view('public.quote', ['q' => $q->load('items', 'contact', 'user'), 'ws' => Tenant::get(), 'expired' => $q->valid_until && $q->valid_until->endOfDay()->lt(now(tz()))]);
    }

    public function answer(Request $r, string $token)
    {
        $q = $this->quote($token);
        abort_unless(in_array($q->status, ['sent', 'viewed'], true), 422, 'Penawaran ini sudah tidak bisa dijawab.');
        $d = $r->validate(['accept' => 'required|boolean', 'signed_name' => 'required_if:accept,1|nullable|string|max:120', 'signature' => ['required_if:accept,1', 'nullable', 'string', 'max:400000', 'regex:#^data:image/png;base64,[A-Za-z0-9+/=]+$#'], 'reason' => 'nullable|string|max:1000'], ['signature.required_if' => 'Tanda tangani dulu di kotaknya.', 'signed_name.required_if' => 'Tulis nama lengkap Anda.']);
        abort_if($d['accept'] && $q->valid_until && $q->valid_until->endOfDay()->lt(now(tz())), 422, 'Penawaran ini sudah lewat masa berlakunya. Minta penawaran baru.');
        if ($d['accept']) {
            $q->update(['status' => 'accepted', 'accepted_at' => now(), 'signed_name' => $d['signed_name'], 'signature' => $d['signature'], 'signed_ip' => $r->ip()]);
            Timelines::add($q->contact, 'quote', 'Menerima penawaran '.$q->number, url: route('quotes.edit', $q), deal: $q->deal);
            EventBus::fire('quote.accepted', ['contact' => $q->contact, 'deal' => $q->deal, 'data' => ['number' => $q->number, 'total' => $q->total]]);
        } else {
            $q->update(['status' => 'rejected']);
            Timelines::add($q->contact, 'quote', 'Menolak penawaran '.$q->number, $d['reason'] ?? null, route('quotes.edit', $q), $q->deal);
        }
        if ($q->user_id) {
            Notifier::send($q->user_id, 'Penawaran '.$q->number.($d['accept'] ? ' diterima' : ' ditolak'), $q->contact?->name.(! empty($d['reason']) ? ': '.$d['reason'] : ''), route('quotes.edit', $q));
        }

        return back()->with('ok', $d['accept'] ? 'Terima kasih. Penawaran sudah Anda setujui.' : 'Terima kasih, jawaban Anda sudah kami terima.');
    }
}
