<?php

namespace App\Http\Controllers\PublicSite;

use App\Http\Controllers\Controller;
use App\Integrations\Receiver;
use App\Models\Channel;
use App\Models\WebhookLog;
use App\Omni\Inbound;
use App\Services\EventBus;
use App\Services\Visitors;
use App\Support\IncomingHook;
use App\Support\Phone;
use App\Support\Tenant;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class WebhookController extends Controller
{
    /** Terima webhook kanal: periksa tanda tangan, jawab secepatnya, lalu proses. */
    public function channel(Request $r, string $type, string $uuid)
    {
        $ch = Channel::withoutGlobalScope('workspace')->where('uuid', $uuid)->where('type', $type)->first();
        abort_unless($ch, 404);

        return Tenant::run($ch->workspace_id, function () use ($r, $ch) {
            abort_if($ch->is_demo || ! $ch->is_active, 404);
            $driver = $ch->driver();
            if ($r->isMethod('get') && ($res = $driver->challenge($r))) {
                return $res;
            }
            abort_if($r->isMethod('get'), 404);
            abort_unless($driver->verify($r), 403, 'Tanda tangan webhook tidak cocok.');
            $payload = method_exists($driver, 'payload') ? $driver->payload($r) : $r->all();
            $log = WebhookLog::create(['workspace_id' => $ch->workspace_id, 'channel_id' => $ch->id, 'driver' => $ch->type, 'payload' => Str::limit(json_encode($payload, JSON_UNESCAPED_UNICODE), 60000, '')]);
            defer(function () use ($ch, $payload, $log) {
                try {
                    Tenant::run($ch->workspace_id, function () use ($ch, $payload, $log) {
                        $n = Inbound::process($ch, $ch->driver()->parse($payload)) + \App\Integrations\Receiver::pageLeads($ch, $payload);
                        $log->update(['status' => $n ? 'done' : 'ignored', 'attempts' => 1]);
                        $ch->update(['last_inbound_at' => now()] + ($ch->status === 'new' ? ['status' => 'connected', 'status_note' => 'Webhook sudah diterima'] : []));
                    });
                } catch (\Throwable $e) {
                    report($e);
                    WebhookLog::withoutGlobalScope('workspace')->where('id', $log->id)->update(['status' => 'failed', 'attempts' => 1, 'error' => Str::limit($e->getMessage(), 1000)]);
                }
            })->always();

            return $driver->webhookResponse();
        });
    }

    /** Lead dan pesanan dari aplikasi yang dipasang di Toko aplikasi. */
    public function app(Request $r, string $app, string $token)
    {
        $a = Receiver::resolve($app, $token);
        abort_unless($a, 404);

        return Tenant::run($a->workspace_id, function () use ($r, $a) {
            if ($r->isMethod('get')) {
                abort_unless($a->app === 'meta_leads' && $r->query('hub_mode') === 'subscribe' && hash_equals(Receiver::verifyToken($a), (string) $r->query('hub_verify_token')), 404);

                return response((string) $r->query('hub_challenge'))->header('Content-Type', 'text/plain');
            }
            abort_if(! $a->is_active, 404);
            abort_if(strlen($r->getContent()) > 500000, 413);
            abort_unless(Receiver::verify($a, $r), 403, 'Tanda tangan webhook tidak cocok.');
            $d = $r->all();
            $ws = $a->workspace_id;
            // Dijawab dulu supaya layanan pengirim tidak menunggu.
            defer(fn () => Tenant::run($ws, fn () => Receiver::handle($a->fresh(), $d)))->always();

            return response()->json(['ok' => true]);
        });
    }

    /** Webhook masuk umum dari Zapier, Make, n8n, atau aplikasi lain. */
    public function incoming(Request $r, string $token)
    {
        $w = IncomingHook::resolve($token);
        abort_unless($w, 404);

        return Tenant::run($w, function () use ($r) {
            $d = $r->except('token');
            abort_if(strlen((string) json_encode($d)) > 200000, 413);
            $pick = fn (array $keys) => collect($keys)->map(fn ($k) => $d[$k] ?? null)->first(fn ($v) => is_scalar($v) && trim((string) $v) !== '');
            $phone = $pick(['phone', 'telepon', 'no_hp', 'whatsapp', 'hp']);
            $mail = $pick(['email']);
            $phone = $phone && Phone::normalize((string) $phone) ? (string) $phone : null;
            $mail = $mail && filter_var($mail, FILTER_VALIDATE_EMAIL) ? (string) $mail : null;
            $c = $phone || $mail ? Visitors::contact(Str::limit((string) $pick(['name', 'nama', 'full_name']), 140, '') ?: null, $phone, $mail, Str::limit((string) ($pick(['source', 'sumber']) ?? 'webhook'), 50, '')) : null;
            EventBus::fire('webhook.received', ['contact' => $c, 'data' => $d]);

            return response()->json(['ok' => true, 'contact_id' => $c?->id]);
        });
    }
}
