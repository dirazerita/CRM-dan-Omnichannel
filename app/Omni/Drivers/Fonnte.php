<?php

namespace App\Omni\Drivers;

use App\Models\Conversation;
use App\Models\Message;
use App\Omni\ChannelException;
use App\Omni\InboundMessage;
use App\Omni\InboundStatus;
use App\Support\Phone;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;

/** Gateway WhatsApp Fonnte (tidak resmi). Dok: docs.fonnte.com */
class Fonnte extends Driver
{
    public function test(): string
    {
        $this->need('token');
        $r = Http::timeout(20)->withHeaders(['Authorization' => $this->channel->cred('token')])->post('https://api.fonnte.com/device');
        if (! $r->json('status')) {
            throw new ChannelException('Fonnte: '.($r->json('reason') ?? 'token tidak diterima'));
        }

        return 'Device '.($r->json('device') ?? '').' status '.($r->json('device_status') ?? '-');
    }

    /** Fonnte tidak menandatangani webhook, jadi keamanannya bertumpu pada URL acak per kanal. */
    public function verify(Request $request): bool
    {
        return true;
    }

    public function send(Message $m, Conversation $c): ?string
    {
        $this->need('token');
        $d = ['target' => $c->contact->phone ?? $c->identity?->external_id, 'message' => $this->textWithOptions($m), 'countryCode' => '0'];
        if ($a = $m->attachments[0] ?? null) {
            $d += ['url' => $this->publicUrl($a), 'filename' => $a['name'] ?? 'berkas'];
        }
        if (is_numeric($m->replyTo?->external_id)) {
            $d['inboxid'] = $m->replyTo->external_id;
        }
        $r = Http::asForm()->timeout(25)->withHeaders(['Authorization' => $this->channel->cred('token')])->post('https://api.fonnte.com/send', $d);
        if (! $r->json('status')) {
            $reason = (string) $r->json('reason');
            throw new ChannelException('Fonnte: '.($reason ?: 'gagal'), $r->serverError(), str_contains($reason, 'token'));
        }

        return (string) ($r->json('id.0') ?? '') ?: null;
    }

    public function parse(array $p): iterable
    {
        if (isset($p['id'], $p['status']) && ! isset($p['message'])) {
            $s = ['sent' => 'sent', 'delivered' => 'delivered', 'read' => 'read', 'failed' => 'failed', 'expired' => 'failed', 'invalid' => 'failed'][strtolower((string) ($p['state'] ?? $p['status']))] ?? null;
            if ($s) {
                yield new InboundStatus($s, (string) $p['id'], $s === 'failed' ? 'Gagal dikirim Fonnte' : null);
            }

            return;
        }
        $sender = (string) ($p['sender'] ?? '');
        if ($sender === '' || ! empty($p['member']) || str_contains($sender, '@g.us')) {
            return;
        }
        $ext = strtolower((string) ($p['extension'] ?? ''));
        $type = match (true) {
            empty($p['url']) => 'text',
            in_array($ext, ['jpg', 'jpeg', 'png', 'webp'], true) => 'image',
            in_array($ext, ['mp4', '3gp'], true) => 'video',
            in_array($ext, ['ogg', 'oga', 'mp3', 'opus', 'm4a'], true) => 'audio',
            default => 'file',
        };
        $loc = ! empty($p['location']) ? explode(',', $p['location']) : null;
        $id = (string) ($p['inboxid'] ?? '');
        yield new InboundMessage(userId: $sender, externalId: $id !== '' && $id !== '0' ? $id : sha1(implode('|', [$p['device'] ?? '', $sender, $p['timestamp'] ?? '', $p['message'] ?? ''])), type: $loc ? 'location' : $type,
            text: (string) ($p['message'] ?? $p['text'] ?? ''), attachments: $type === 'text' ? [] : [array_filter(['type' => $type, 'url' => $p['url'], 'name' => $p['filename'] ?? null])],
            payload: $loc ? ['location' => ['lat' => (float) $loc[0], 'lng' => (float) ($loc[1] ?? 0)]] : [], name: $p['name'] ?? null, phone: Phone::normalize($sender),
            at: ! empty($p['timestamp']) && is_numeric($p['timestamp']) ? Carbon::createFromTimestamp((int) $p['timestamp']) : null);
    }
}
