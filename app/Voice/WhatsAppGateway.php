<?php

namespace App\Voice;

use App\Models\Call;
use App\Models\CallLeg;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

/** Panggilan WhatsApp. Suara mengalir langsung antara browser petugas dan Meta lewat WebRTC. */
class WhatsAppGateway implements Gateway
{
    private function post(Call $c, array $body): Response
    {
        $ch = $c->channel;
        try {
            return Http::withToken((string) $ch->cred('access_token'))->timeout(15)->post('https://graph.facebook.com/'.config('omni.graph_version').'/'.$ch->cred('phone_number_id').'/calls', ['messaging_product' => 'whatsapp'] + $body);
        } catch (\Throwable $e) {
            report($e);
            abort(422, 'Meta tidak bisa dihubungi. Coba lagi.');
        }
    }

    private function check(Response $r): Response
    {
        if ($r->failed()) {
            $code = (int) $r->json('error.code');
            abort(422, match ($code) {
                138006 => 'Pelanggan belum memberi izin ditelepon. Kirim permintaan izin lewat chat dulu.',
                138000 => 'Fitur panggilan belum dinyalakan di nomor WhatsApp ini. Nyalakan di halaman Kanal.',
                default => 'Meta menolak: '.($r->json('error.error_data.details') ?? $r->json('error.message') ?? 'kode '.$r->status()),
            });
        }

        return $r;
    }

    public function ring(Call $call, CallLeg $leg): ?string
    {
        return null;
    }

    public function drop(CallLeg $leg): void {}

    public function accept(Call $c, string $sdp): void
    {
        $s = ['sdp_type' => 'answer', 'sdp' => $sdp];
        $this->check($this->post($c, ['call_id' => $c->external_id, 'action' => 'pre_accept', 'session' => $s]));
        $this->check($this->post($c, ['call_id' => $c->external_id, 'action' => 'accept', 'session' => $s, 'biz_opaque_callback_data' => $c->uuid]));
    }

    public function dialCustomer(Call $call, string $step = 'pelanggan'): ?string
    {
        $id = (string) ($call->conversation?->identity?->external_id ?? $call->phone);
        $to = preg_match('/^[A-Z]{2}\./', $id) ? ['recipient' => $id] : ['to' => $id];

        return (string) $this->check($this->post($call, $to + ['action' => 'connect', 'session' => ['sdp_type' => 'offer', 'sdp' => (string) $call->offer], 'biz_opaque_callback_data' => $call->uuid]))->json('calls.0.id');
    }

    public function hangup(Call $call): void
    {
        if ($call->external_id) {
            $this->post($call, ['call_id' => $call->external_id, 'action' => $call->direction === 'in' && ! $call->answered_at ? 'reject' : 'terminate']);
        }
    }

    public function hold(Call $call, bool $on): void
    {
        abort(422, 'Panggilan WhatsApp belum bisa ditahan.');
    }

    public function send(Call $call, string $step): void
    {
        $this->hangup($call);
    }
}
