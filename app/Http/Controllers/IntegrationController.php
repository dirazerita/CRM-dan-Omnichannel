<?php

namespace App\Http\Controllers;

use App\Models\ApiToken;
use App\Models\OutgoingWebhook;
use App\Models\WebhookDelivery;
use App\Support\Audit;
use App\Support\IncomingHook;
use App\Support\Tenant;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class IntegrationController extends Controller
{
    public function index()
    {
        return view('settings.integrations', ['tokens' => ApiToken::with('user')->latest('id')->get(), 'hooks' => OutgoingWebhook::orderBy('name')->get(), 'incoming' => IncomingHook::url(Tenant::get())]);
    }

    public function token(Request $r)
    {
        if ($r->boolean('ganti')) {
            Tenant::get()->putSettings(['webhook.version' => (int) Tenant::setting('webhook.version', 1) + 1]);

            return $this->done('Alamat webhook masuk diganti. Alamat lama tidak berlaku lagi.');
        }
        $d = $r->validate(['name' => 'required|string|max:80', 'can_write' => 'boolean']);
        $plain = 'crm_'.Str::random(44);
        $t = ApiToken::create(['user_id' => $r->user()->id, 'name' => $d['name'], 'can_write' => $r->boolean('can_write'), 'token_hash' => hash('sha256', $plain), 'hint' => substr($plain, 0, 8)]);
        Audit::log('tambah', $t, 'Membuat token API '.$t->name);

        return back()->with('token', $plain);
    }

    public function revoke(ApiToken $token)
    {
        Audit::log('hapus', $token, 'Mencabut token API '.$token->name);
        $token->delete();

        return $this->done('Token dicabut');
    }

    public function docs()
    {
        return view('settings.docs');
    }

    public function logs()
    {
        return view('settings.webhook-logs', ['rows' => WebhookDelivery::whereIn('outgoing_webhook_id', OutgoingWebhook::pluck('id'))->with('hook')->latest('id')->paginate(40)]);
    }
}
