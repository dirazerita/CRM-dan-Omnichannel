<?php

namespace App\Omni\Drivers;

use App\Omni\ChannelException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response as HttpResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Symfony\Component\HttpFoundation\Response;

/** Bagian yang sama untuk WhatsApp, Messenger, dan Instagram. */
abstract class MetaDriver extends Driver
{
    protected string $host = 'https://graph.facebook.com';

    protected function api(): PendingRequest
    {
        $this->need('access_token');

        return Http::baseUrl($this->host.'/'.config('omni.graph_version'))->withToken($this->channel->cred('access_token'))->acceptJson()->timeout(25);
    }

    public function challenge(Request $request): ?Response
    {
        $ok = $request->query('hub_mode') === 'subscribe'
            && hash_equals((string) ($this->channel->setting('verify_token') ?: '-'), (string) $request->query('hub_verify_token'));

        return $ok ? response((string) $request->query('hub_challenge'))->header('Content-Type', 'text/plain') : response('Token salah', 403);
    }

    public function verify(Request $request): bool
    {
        $secret = $this->channel->cred('app_secret');
        if (! $secret) {
            return false;
        }

        return hash_equals('sha256='.hash_hmac('sha256', $request->getContent(), $secret), (string) $request->header('X-Hub-Signature-256'));
    }

    protected function metaFail(HttpResponse $r): never
    {
        $code = (int) $r->json('error.code');
        $sub = (int) $r->json('error.error_subcode');
        $detail = $r->json('error.error_data.details') ?? $r->json('error.message') ?? 'kode '.$r->status();
        $known = [
            0 => 'Token tidak berlaku lagi. Hubungkan ulang kanal.', 190 => 'Token tidak berlaku lagi. Hubungkan ulang kanal.',
            10 => 'Aplikasi Meta belum punya izin untuk mengirim pesan ini.', 200 => 'Aplikasi Meta belum punya izin untuk mengirim pesan ini.',
            131047 => 'Sudah lewat 24 jam sejak pesan terakhir pelanggan. Kirim template.', 131026 => 'Pesan tidak bisa diantar. Nomor mungkin tidak memakai WhatsApp.',
            131049 => 'Meta menahan pesan pemasaran ini agar pelanggan tidak terlalu banyak menerima iklan. Coba lagi besok.', 131050 => 'Pelanggan berhenti menerima pesan pemasaran.',
            131042 => 'Ada masalah pembayaran di akun Meta Anda.', 130403 => 'Pelanggan memblokir nomor Anda.', 132000 => 'Jumlah isian template tidak cocok.', 132001 => 'Template tidak ditemukan di akun Meta.',
            132015 => 'Template sedang dijeda Meta.', 132016 => 'Template dinonaktifkan Meta.', 131051 => 'Jenis pesan tidak didukung.', 131053 => 'Berkas ditolak WhatsApp. Periksa jenis dan ukurannya.',
            133010 => 'Nomor belum didaftarkan ke Cloud API.', 551 => 'Pelanggan sedang tidak bisa menerima pesan.',
        ];
        $msg = $known[$code] ?? ($sub === 2018278 || $code === 1545041 ? 'Jendela balasan sudah habis.' : 'Meta: '.mb_substr($detail, 0, 200));
        throw new ChannelException($msg, in_array($code, [1, 2, 4, 80007, 130429, 131000, 131016, 131056, 613], true) || $r->serverError(), in_array($code, [0, 190], true));
    }
}
