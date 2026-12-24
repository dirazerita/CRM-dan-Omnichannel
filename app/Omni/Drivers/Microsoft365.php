<?php

namespace App\Omni\Drivers;

use App\Models\Conversation;
use App\Models\Message;
use App\Omni\InboundMessage;
use Carbon\Carbon;
use Illuminate\Support\Str;

/** Email Microsoft 365 dan Outlook lewat Microsoft Graph. */
class Microsoft365 extends Driver
{
    use UsesOAuth;

    private const API = 'https://graph.microsoft.com/v1.0/me';

    protected function oauth(): array
    {
        $t = 'https://login.microsoftonline.com/'.rawurlencode((string) $this->channel->cred('tenant', 'common')).'/oauth2/v2.0/';

        return ['auth' => $t.'authorize', 'token' => $t.'token', 'scopes' => 'offline_access User.Read Mail.ReadWrite Mail.Send'];
    }

    public function test(): string
    {
        $r = $this->http()->get(self::API, ['$select' => 'mail,userPrincipalName']);
        if ($r->failed()) {
            $this->fail($r, 'Microsoft');
        }
        $mail = mb_strtolower((string) ($r->json('mail') ?: $r->json('userPrincipalName')));
        $this->channel->putState(['address' => $mail]);

        return 'Terhubung ke '.$mail;
    }

    public function poll(): iterable
    {
        $url = $this->channel->state['delta'] ?? self::API.'/mailFolders/inbox/messages/delta?'.http_build_query(['changeType' => 'created', '$filter' => 'receivedDateTime ge '.now()->subDay()->format('Y-m-d\TH:i:s\Z'),
            '$select' => 'subject,from,receivedDateTime,hasAttachments,internetMessageId,internetMessageHeaders,body,uniqueBody,conversationId']);
        for ($i = 0; $i < 10 && $url; $i++) {
            $r = $this->http()->withHeaders(['Prefer' => 'odata.maxpagesize=25, IdType="ImmutableId", outlook.body-content-type="text"'])->get($url);
            if ($r->status() === 410) {
                $this->channel->putState(['delta' => null]);

                return;
            }
            if ($r->failed()) {
                $this->fail($r, 'Microsoft');
            }
            foreach ($r->json('value') ?? [] as $x) {
                if (! isset($x['@removed']) && ($in = $this->toInbound($x))) {
                    yield $in;
                }
            }
            // Nama kuncinya mengandung titik, jadi tidak bisa dibaca dengan notasi titik.
            $all = $r->json();
            $url = $all['@odata.nextLink'] ?? null;
            $this->channel->putState(['delta' => $url ?? $all['@odata.deltaLink'] ?? null]);
        }
    }

    private function toInbound(array $x): ?InboundMessage
    {
        $from = $x['from']['emailAddress'] ?? [];
        $address = mb_strtolower((string) ($from['address'] ?? ''));
        $h = collect($x['internetMessageHeaders'] ?? [])->mapWithKeys(fn ($r) => [strtolower($r['name']) => $r['value']]);
        $auto = strtolower((string) ($h['auto-submitted'] ?? ''));
        if ($address === '' || $address === ($this->channel->state['address'] ?? '') || ($auto !== '' && $auto !== 'no') || in_array(strtolower((string) ($h['precedence'] ?? '')), ['bulk', 'list', 'junk'], true)) {
            return null;
        }
        $files = [];
        if (! empty($x['hasAttachments'])) {
            foreach ($this->http()->get(self::API.'/messages/'.$x['id'].'/attachments')->json('value') ?? [] as $a) {
                if (! empty($a['contentBytes']) && empty($a['isInline'])) {
                    $files[] = ['type' => str_starts_with((string) $a['contentType'], 'image/') ? 'image' : 'file', 'raw' => base64_decode($a['contentBytes']), 'name' => $a['name'], 'mime' => $a['contentType']];
                }
            }
        }
        preg_match_all('/[^\s<>,]+@[^\s<>,]+/', ($h['in-reply-to'] ?? '').' '.($h['references'] ?? ''), $refs);

        return new InboundMessage(userId: $address, externalId: trim((string) ($x['internetMessageId'] ?? $x['id']), '<> '), text: Email::stripQuoted(trim((string) ($x['uniqueBody']['content'] ?? $x['body']['content'] ?? ''))), attachments: $files, payload: ['graph_id' => $x['id']],
            name: $from['name'] ?? $address, email: $address, at: isset($x['receivedDateTime']) ? Carbon::parse($x['receivedDateTime']) : null, kind: 'email', subject: ($x['subject'] ?? '') ?: '(tanpa subjek)', meta: ['references' => $refs[0]]);
    }

    public function send(Message $m, Conversation $c): ?string
    {
        $html = $m->payload['html'] ?? nl2br(e($this->textWithOptions($m)));
        $msg = ['body' => ['contentType' => 'HTML', 'content' => $html], 'attachments' => collect($m->attachments ?? [])->map(fn ($a) => ($p = $this->localPath($a)) ? ['@odata.type' => '#microsoft.graph.fileAttachment', 'name' => $a['name'] ?? basename($p), 'contentType' => $a['mime'] ?? 'application/octet-stream', 'contentBytes' => base64_encode(file_get_contents($p))] : null)->filter()->values()->all()];
        $last = empty($m->payload['subject']) ? $c->messages()->where('direction', 'in')->latest('id')->first()?->payload['graph_id'] ?? null : null;
        if ($last) {
            // Membalas lewat Graph menjaga utas email tetap menyatu.
            $draft = $this->http()->withHeaders(['Prefer' => 'IdType="ImmutableId"'])->post(self::API.'/messages/'.$last.'/createReply', (object) []);
            if ($id = $draft->json('id')) {
                $body = $html.'<br><br>'.Str::of((string) $draft->json('body.content'))->replaceMatches('/^.*?<body[^>]*>|<\/body>.*$/is', '');
                $r = $this->http()->patch(self::API.'/messages/'.$id, ['body' => ['contentType' => 'HTML', 'content' => $body]]);
                foreach ($msg['attachments'] as $a) {
                    $r = $r->failed() ? $r : $this->http()->post(self::API.'/messages/'.$id.'/attachments', $a);
                }
                $r = $r->failed() ? $r : $this->http()->post(self::API.'/messages/'.$id.'/send');
                if ($r->failed()) {
                    $this->fail($r, 'Microsoft');
                }

                return trim((string) $draft->json('internetMessageId'), '<> ') ?: null;
            }
        }
        $r = $this->http()->post(self::API.'/sendMail', ['message' => $msg + ['subject' => $m->payload['subject'] ?? $c->subject ?? 'Pesan dari '.$this->channel->name, 'toRecipients' => [['emailAddress' => ['address' => $c->identity?->external_id ?? $c->contact->email]]]]]);
        if ($r->failed()) {
            $this->fail($r, 'Microsoft');
        }

        return null;
    }
}
