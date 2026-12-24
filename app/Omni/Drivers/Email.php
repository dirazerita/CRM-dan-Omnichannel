<?php

namespace App\Omni\Drivers;

use App\Models\Conversation;
use App\Models\Message;
use App\Omni\ChannelException;
use App\Omni\InboundMessage;
use Carbon\Carbon;
use Illuminate\Support\Str;
use Symfony\Component\Mailer\Mailer;
use Symfony\Component\Mailer\Transport\Smtp\EsmtpTransport;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\Email as Mime;
use Webklex\PHPIMAP\ClientManager;

/** Email tim lewat IMAP (masuk) dan SMTP (keluar). */
class Email extends Driver
{
    private function imap()
    {
        $this->need('address', 'password', 'imap_host');
        $c = $this->channel;

        return (new ClientManager)->make(['host' => $c->cred('imap_host'), 'port' => (int) $c->cred('imap_port', 993), 'encryption' => 'ssl', 'validate_cert' => true,
            'username' => $c->cred('username', $c->cred('address')), 'password' => $c->cred('password'), 'protocol' => 'imap', 'timeout' => 20]);
    }

    private function smtp(): EsmtpTransport
    {
        $this->need('address', 'password', 'smtp_host');
        $c = $this->channel;
        $port = (int) $c->cred('smtp_port', 465);
        $t = new EsmtpTransport($c->cred('smtp_host'), $port, $port === 465);
        $t->setUsername($c->cred('username', $c->cred('address')));
        $t->setPassword($c->cred('password'));

        return $t;
    }

    public function test(): string
    {
        try {
            $this->imap()->connect();
            $t = $this->smtp();
            $t->start();
            $t->stop();
        } catch (ChannelException $e) {
            throw $e;
        } catch (\Throwable $e) {
            throw new ChannelException('Gagal masuk ke server email: '.Str::limit($e->getMessage(), 160));
        }

        return 'IMAP dan SMTP berhasil masuk';
    }

    public function send(Message $m, Conversation $c): ?string
    {
        $to = $c->identity?->external_id ?? $c->contact->email;
        $host = Str::after($this->channel->cred('address', 'local@localhost'), '@');
        $id = $m->uuid.'@'.$host;
        $subject = $m->payload['subject'] ?? $c->subject ?? 'Pesan dari '.$this->channel->name;
        $mail = (new Mime)->from(new Address($this->channel->cred('address'), (string) $this->channel->cred('from_name', $this->channel->name)))->to($to)->subject($subject);
        $html = $m->payload['html'] ?? nl2br(e($this->textWithOptions($m)));
        $mail->html($html)->text(trim(strip_tags(str_replace(['<br>', '<br />', '</p>'], "\n", $html))));
        $mail->getHeaders()->addIdHeader('Message-ID', $id);
        $refs = $c->messages()->whereNotNull('external_id')->latest('id')->limit(10)->pluck('external_id')->reverse()->filter(fn ($x) => str_contains($x, '@'))->values();
        if ($refs->isNotEmpty() && empty($m->payload['subject'])) {
            $mail->getHeaders()->addTextHeader('In-Reply-To', '<'.$refs->last().'>');
            $mail->getHeaders()->addTextHeader('References', $refs->map(fn ($r) => "<{$r}>")->implode(' '));
        }
        if ($u = $m->payload['unsubscribe_url'] ?? null) {
            $mail->getHeaders()->addTextHeader('List-Unsubscribe', '<'.$u.'>');
        }
        foreach ($m->attachments ?? [] as $a) {
            if ($p = $this->localPath($a)) {
                $mail->attachFromPath($p, $a['name'] ?? null);
            }
        }
        try {
            (new Mailer($this->smtp()))->send($mail);
        } catch (\Throwable $e) {
            throw new ChannelException('Email gagal dikirim: '.Str::limit($e->getMessage(), 160), true);
        }

        return $id;
    }

    public function poll(): iterable
    {
        $client = $this->imap();
        $client->connect();
        $folder = $client->getFolder('INBOX');
        $state = $this->channel->state ?? [];
        $last = (int) ($state['uid'] ?? 0);
        $q = $folder->query()->leaveUnread()->setFetchOrder('asc');
        $list = $last ? $q->getByUidGreater($last) : $q->since(now()->subDay())->limit(50)->get();
        foreach ($list as $mail) {
            $uid = (int) $mail->getUid();
            if ($uid <= $last) {
                continue;
            }
            if ($i = $this->toInbound($mail)) {
                yield $i;
            }
            $last = max($last, $uid);
            $this->channel->putState(['uid' => $last]);
        }
    }

    private function toInbound($mail): ?InboundMessage
    {
        $from = $mail->getFrom()[0] ?? null;
        $address = mb_strtolower((string) ($from->mail ?? ''));
        $auto = strtolower((string) $mail->getHeader()->get('auto_submitted'));
        $bulk = strtolower((string) $mail->getHeader()->get('precedence'));
        if ($address === '' || $address === mb_strtolower((string) $this->channel->cred('address')) || ($auto !== '' && $auto !== 'no') || in_array($bulk, ['bulk', 'list', 'junk'], true)) {
            return null;
        }
        $text = trim((string) $mail->getTextBody()) ?: trim(html_entity_decode(strip_tags(preg_replace('/<(style|script)\b.*?<\/\1>/is', '', (string) $mail->getHTMLBody()))));
        $files = [];
        foreach ($mail->getAttachments() as $a) {
            if ($a->getSize() <= 20 * 1024 * 1024) {
                $files[] = ['type' => str_starts_with((string) $a->getMimeType(), 'image/') ? 'image' : 'file', 'raw' => $a->getContent(), 'name' => $a->getName(), 'mime' => $a->getMimeType()];
            }
        }
        $refs = trim((string) $mail->getInReplyTo()).' '.$mail->getReferences();
        preg_match_all('/[^\s<>,]+@[^\s<>,]+/', $refs, $m);

        return new InboundMessage(userId: $address, externalId: trim((string) $mail->getMessageId(), '<> '), text: self::stripQuoted($text), attachments: $files, name: $from->personal ?: $address, email: $address,
            at: Carbon::parse((string) $mail->getDate()), kind: 'email', subject: (string) $mail->getSubject() ?: '(tanpa subjek)', meta: ['references' => $m[0]]);
    }

    /** Buang kutipan email lama di bawah balasan. */
    public static function stripQuoted(string $text): string
    {
        $cut = preg_split('/\R(?:On .{5,200} wrote:|Pada .{5,200} menulis:|-----Original Message-----|_{10,})\s*\R?/su', $text, 2)[0];
        $lines = array_filter(explode("\n", $cut), fn ($l) => ! str_starts_with(ltrim($l), '>'));
        $out = trim(implode("\n", $lines));

        return $out !== '' ? $out : trim($text);
    }
}
