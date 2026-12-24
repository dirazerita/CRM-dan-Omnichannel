<?php

namespace App\Http\Controllers;

use App\Models\AppInstall;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;

/** Layar chat resmi Blibli Seller Center yang ditanam di sini. Blibli tidak membuka isi chatnya lewat API. */
class BlibliChatController extends Controller
{
    private function install(): ?AppInstall
    {
        return AppInstall::where('app', 'blibli_chat')->where('is_active', true)->first();
    }

    public function show()
    {
        return view('inbox.blibli', ['on' => (bool) $this->install()]);
    }

    /** Token sekali pakai, berlaku satu menit. Blibli membatasi 10 token per jam untuk tiap toko. */
    public function token()
    {
        $a = $this->install();
        abort_unless($a, 404);
        $k = 'blibli-chat:'.$a->id;
        abort_if(RateLimiter::tooManyAttempts($k, 10), 429, 'Blibli membatasi 10 kali buka per jam. Coba lagi '.ceil(RateLimiter::availableIn($k) / 60).' menit lagi.');
        RateLimiter::hit($k, 3600);
        $q = http_build_query(['requestId' => 'crm-'.Str::uuid(), 'storeCode' => $a->value('shop'), 'username' => $a->value('email'), 'storeId' => 10001, 'channelId' => 'crm-omnichannel']);
        try {
            $r = Http::withBasicAuth((string) $a->value('client'), (string) $a->value('key'))->withHeaders(['Api-Seller-Key' => (string) $a->value('secret')])->acceptJson()->timeout(20)->post('https://api.blibli.com/v2/proxy/seller/v1/chats/tokens?'.$q);
            $t = (string) $r->json('content.token');
            $e = $t === '' ? 'Blibli: '.mb_substr((string) ($r->json('errorMessage') ?? 'kode '.$r->status()), 0, 250) : null;
        } catch (\Illuminate\Http\Client\ConnectionException) {
            [$t, $e] = ['', 'Blibli tidak bisa dihubungi. Coba lagi sebentar.'];
        }
        $a->update(['last_run_at' => now(), 'last_error' => $e] + ($e ? [] : ['runs' => $a->runs + 1]));
        abort_if($e, 422, (string) $e);

        return response()->json(['url' => 'https://seller.blibli.com/conversations?'.http_build_query(['authToken' => $t, 'mode' => 'iframe'])]);
    }
}
