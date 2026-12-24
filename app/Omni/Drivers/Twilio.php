<?php

namespace App\Omni\Drivers;

use App\Models\Conversation;
use App\Models\Message;
use App\Omni\InboundMessage;
use App\Omni\InboundStatus;
use App\Support\Phone;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Symfony\Component\HttpFoundation\Response;

/** SMS Twilio. Dok: www.twilio.com/docs/messaging */
class Twilio extends Driver
{
    private function base(): string
    {
        $this->need('account_sid', 'auth_token');

        return 'https://api.twilio.com/2010-04-01/Accounts/'.$this->channel->cred('account_sid');
    }

    public function test(): string
    {
        $r = Http::withBasicAuth($this->channel->cred('account_sid', ''), $this->channel->cred('auth_token', ''))->timeout(20)->get($this->base().'.json');
        if ($r->failed()) {
            $this->fail($r, 'Twilio');
        }

        return 'Terhubung ke akun '.$r->json('friendly_name');
    }

    public static function signature(string $url, array $params, string $token): string
    {
        ksort($params);
        foreach ($params as $k => $v) {
            $url .= $k.$v;
        }

        return base64_encode(hash_hmac('sha1', $url, $token, true));
    }

    public function verify(Request $request): bool
    {
        $t = $this->channel->cred('auth_token');

        return $t && hash_equals(self::signature($this->channel->webhookUrl(), $request->post(), $t), (string) $request->header('X-Twilio-Signature'));
    }

    public function webhookResponse(): Response
    {
        return response('<?xml version="1.0" encoding="UTF-8"?><Response/>')->header('Content-Type', 'text/xml');
    }

    public function send(Message $m, Conversation $c): ?string
    {
        $from = (string) $this->channel->cred('from');
        $d = ['To' => '+'.($c->contact->phone ?? $c->identity?->external_id), 'Body' => mb_substr($this->textWithOptions($m), 0, 1600), 'StatusCallback' => $this->channel->webhookUrl()]
            + (str_starts_with($from, 'MG') ? ['MessagingServiceSid' => $from] : ['From' => $from]);
        if ($a = $m->attachments[0] ?? null) {
            $d['MediaUrl'] = $this->publicUrl($a);
        }
        $r = Http::asForm()->withBasicAuth($this->channel->cred('account_sid', ''), $this->channel->cred('auth_token', ''))->timeout(25)->post($this->base().'/Messages.json', $d);
        if ($r->failed()) {
            $this->fail($r, 'Twilio');
        }

        return $r->json('sid');
    }

    public function parse(array $p): iterable
    {
        if (! empty($p['MessageStatus']) && empty($p['Body'])) {
            $s = ['sent' => 'sent', 'delivered' => 'delivered', 'read' => 'read', 'failed' => 'failed', 'undelivered' => 'failed'][$p['MessageStatus']] ?? null;
            if ($s) {
                yield new InboundStatus($s, $p['MessageSid'], $s === 'failed' ? 'Kode Twilio '.($p['ErrorCode'] ?? '-') : null);
            }

            return;
        }
        $from = (string) ($p['From'] ?? '');
        $att = [];
        for ($i = 0; $i < (int) ($p['NumMedia'] ?? 0); $i++) {
            $mime = (string) ($p['MediaContentType'.$i] ?? '');
            $att[] = ['type' => in_array(explode('/', $mime)[0], ['image', 'video', 'audio'], true) ? explode('/', $mime)[0] : 'file', 'url' => $p['MediaUrl'.$i], 'mime' => $mime];
        }
        yield new InboundMessage(userId: ltrim($from, '+'), externalId: $p['MessageSid'] ?? null, type: $att[0]['type'] ?? 'text', text: $p['Body'] ?? '', attachments: $att, phone: Phone::normalize($from));
    }
}
