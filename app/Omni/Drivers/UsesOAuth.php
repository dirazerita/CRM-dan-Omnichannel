<?php

namespace App\Omni\Drivers;

use App\Omni\ChannelException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;

/** Kanal yang disambungkan lewat tombol "Hubungkan akun": masuk di situs penyedia, lalu token diperbarui sendiri. */
trait UsesOAuth
{
    /** @return array{auth:string,token:string,scopes:string,extra?:array,basic?:bool} */
    abstract protected function oauth(): array;

    public function authUrl(string $redirect, string $state, string $verifier): string
    {
        $this->need('client_id', 'client_secret');
        $o = $this->oauth();

        return $o['auth'].'?'.http_build_query(['response_type' => 'code', 'client_id' => $this->channel->cred('client_id'), 'redirect_uri' => $redirect, 'scope' => $o['scopes'], 'state' => $state,
            'code_challenge' => rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '='), 'code_challenge_method' => 'S256'] + ($o['extra'] ?? []));
    }

    public function exchange(string $code, string $redirect, string $verifier): void
    {
        $this->tokenRequest(['grant_type' => 'authorization_code', 'code' => $code, 'redirect_uri' => $redirect, 'code_verifier' => $verifier]);
    }

    private function tokenRequest(array $data): void
    {
        $o = $this->oauth();
        $id = $this->channel->cred('client_id');
        $secret = $this->channel->cred('client_secret');
        $req = Http::asForm()->acceptJson()->timeout(25);
        $r = ! empty($o['basic']) ? $req->withBasicAuth($id, $secret)->post($o['token'], $data + ['client_id' => $id]) : $req->post($o['token'], $data + ['client_id' => $id, 'client_secret' => $secret]);
        if (! ($t = $r->json('access_token'))) {
            throw new ChannelException('Penyedia menolak sambungan: '.mb_substr((string) ($r->json('error_description') ?? $r->json('error') ?? 'kode '.$r->status()), 0, 200), $r->serverError(), ! $r->serverError());
        }
        $this->channel->update(['credentials' => array_merge($this->channel->credentials ?? [], ['access_token' => $t, 'refresh_token' => $r->json('refresh_token') ?: $this->channel->cred('refresh_token')])]);
        $this->channel->putState(['token_until' => now()->addSeconds((int) ($r->json('expires_in') ?? 3600))->toIso8601String()]);
    }

    public function refreshToken(): void
    {
        if ($rt = $this->channel->cred('refresh_token')) {
            $this->tokenRequest(['grant_type' => 'refresh_token', 'refresh_token' => $rt]);
        }
    }

    protected function http(): PendingRequest
    {
        if (! $this->channel->cred('access_token')) {
            throw new ChannelException('Akun belum dihubungkan. Buka kanal ini lalu tekan Hubungkan akun.', needsReconnect: true);
        }
        $until = $this->channel->state['token_until'] ?? null;
        if (! $until || now()->addMinutes(3)->gte($until)) {
            $this->refreshToken();
        }

        return Http::withToken($this->channel->cred('access_token'))->acceptJson()->timeout(25);
    }
}
