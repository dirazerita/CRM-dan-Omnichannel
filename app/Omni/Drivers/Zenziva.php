<?php

namespace App\Omni\Drivers;

use App\Models\Conversation;
use App\Models\Message;
use App\Omni\ChannelException;
use App\Support\SafeHttp;

/** SMS keluar lewat Zenziva. Format dari paket komunitas; cocokkan alamat API dengan dasbor. */
class Zenziva extends Driver
{
    public function test(): string
    {
        $this->need('userkey', 'passkey');

        return 'Kunci tersimpan. Zenziva tidak menyediakan uji koneksi tanpa biaya, jadi coba kirim satu SMS.';
    }

    public function send(Message $m, Conversation $c): ?string
    {
        $this->need('userkey', 'passkey');
        $url = $this->channel->cred('base_url', 'https://console.zenziva.net/reguler/api/sendsms/');
        $r = SafeHttp::to($url)->asForm()->post($url, ['userkey' => $this->channel->cred('userkey'), 'passkey' => $this->channel->cred('passkey'), 'to' => $c->contact->phone, 'message' => $this->textWithOptions($m)]);
        if ((string) $r->json('status') !== '1') {
            throw new ChannelException('Zenziva: '.($r->json('text') ?? 'gagal'), $r->serverError());
        }

        return (string) $r->json('messageId');
    }
}
