<?php

namespace App\Omni;

use App\Models\Channel;
use App\Models\Contact;
use App\Models\ContactIdentity;
use App\Models\Conversation;
use App\Models\Message;
use App\Services\Campaigns;
use App\Services\Notifier;
use App\Services\Sla;
use App\Support\Tenant;
use Illuminate\Support\Str;

/** Semua pesan keluar melewati kelas ini, dari agen, bot, AI, kampanye, maupun sistem. */
class Outbound
{
    /**
     * @param  array{type?:string,body?:?string,attachments?:array,payload?:array,reply_to_id?:?int}  $data
     * @param  array{user_id?:?int,sender_type?:string,scheduled_at?:mixed,campaign_id?:?int}  $opts
     */
    public static function send(Conversation $c, array $data, array $opts = []): Message
    {
        $sender = $opts['sender_type'] ?? 'user';
        $files = array_values($data['attachments'] ?? []);
        $type = $data['type'] ?? ($files[0]['type'] ?? (isset($data['payload']['template']) ? 'template' : 'text'));
        $m = Message::create([
            'conversation_id' => $c->id, 'channel_id' => $c->channel_id, 'direction' => 'out', 'sender_type' => $sender, 'user_id' => $opts['user_id'] ?? null, 'type' => $type,
            'body' => $data['body'] ?? null, 'attachments' => $files ?: null, 'payload' => ($data['payload'] ?? null) ?: null, 'reply_to_id' => $data['reply_to_id'] ?? null,
            'status' => empty($opts['scheduled_at']) ? 'queued' : 'scheduled', 'scheduled_at' => $opts['scheduled_at'] ?? null, 'campaign_id' => $opts['campaign_id'] ?? null,
            'is_simulated' => $c->channel->is_demo && $c->channel->type !== 'webchat',
        ]);
        if ($m->status === 'scheduled') {
            return $m;
        }
        self::afterSent($c, $m, $sender === 'user');
        self::dispatch($m);

        return $m;
    }

    /** Perbarui percakapan begitu balasan dibuat, tanpa menunggu kanal menjawab. */
    public static function afterSent(Conversation $c, Message $m, bool $human): void
    {
        // Broadcast tidak menimpa chat yang masih menunggu balasan.
        if (! $m->campaign_id || ! $c->waiting_since) {
            $c->fill(['last_preview' => $m->preview(), 'last_direction' => 'out', 'last_message_at' => now()]);
        }
        if ($m->sender_type !== 'system' && ! $m->campaign_id) {
            if ($human && ! $c->first_response_at && $c->last_inbound_at) {
                $from = $c->messages()->where('direction', 'in')->oldest('id')->value('created_at') ?? $c->created_at;
                $c->first_response_at = now();
                $c->first_response_seconds = max(0, (int) \Carbon\Carbon::parse($from)->diffInSeconds(now()));
            }
            Sla::stopWaiting($c);
            $c->unread_count = 0;
        }
        if ($human) {
            $c->bot_active = false;
            $c->bot_state = null;
        }
        $c->save();
        $c->contact?->update(['last_contacted_at' => now()]);
    }

    /** Kirim setelah halaman selesai dijawab, agar agen tidak menunggu dan hosting tanpa worker tetap jalan. */
    public static function dispatch(Message $m): void
    {
        $ws = $m->workspace_id;
        $id = $m->id;
        $run = fn () => Tenant::run($ws, fn () => self::deliver(Message::find($id)));
        app()->runningInConsole() ? $run() : defer($run)->always();
    }

    public static function deliver(?Message $m): void
    {
        if (! $m || ! in_array($m->status, ['queued', 'failed', 'scheduled'], true)) {
            return;
        }
        $c = $m->conversation;
        $channel = $c->channel;
        // Klaim dulu supaya cron dan permintaan web tidak mengirim pesan yang sama.
        $claimed = Message::where('id', $m->id)->where('status', $m->status)->where('attempts', $m->attempts)->update(['status' => 'sending', 'attempts' => $m->attempts + 1]);
        if (! $claimed) {
            return;
        }
        $m->refresh();
        try {
            if (! $channel->is_active) {
                throw new ChannelException('Kanal '.$channel->name.' sedang dimatikan.');
            }
            if (! $c->windowOpen() && empty($m->payload['template']) && ! self::canUseHumanTag($c, $m)) {
                $h = $channel->def()['window'];
                throw new ChannelException("Sudah lewat {$h} jam sejak pesan terakhir pelanggan.".(! empty($channel->def()['templates']) ? ' Kirim template.' : ' Tunggu pelanggan menulis lagi.'));
            }
            $id = $channel->driver()->send($m, $c);
            $now = now();
            $m->fill(['status' => 'sent', 'sent_at' => $now, 'error' => null]);
            $m->external_id ??= $id;
            if ($m->is_simulated) {
                $m->fill(['status' => 'delivered', 'delivered_at' => $now]);
            }
            $m->save();
            if ($channel->status === 'error') {
                $channel->update(['status' => 'connected', 'status_note' => null]);
            }
        } catch (ChannelException $e) {
            $m->update(['status' => 'failed', 'error' => Str::limit($e->getMessage(), 480), 'payload' => array_merge($m->payload ?? [], $e->retryable ? ['retry' => true] : [])]);
            if ($e->needsReconnect) {
                self::channelBroken($channel, $e->getMessage());
            }
        } catch (\Throwable $e) {
            report($e);
            $m->update(['status' => 'failed', 'error' => 'Gangguan jaringan saat mengirim. Akan dicoba lagi.', 'payload' => array_merge($m->payload ?? [], ['retry' => true])]);
        }
        Campaigns::syncRecipient($m);
    }

    private static function canUseHumanTag(Conversation $c, Message $m): bool
    {
        return ! empty($c->channel->def()['human_agent']) && $m->sender_type === 'user' && $c->last_inbound_at?->gt(now()->subDays(7));
    }

    private static function channelBroken(Channel $channel, string $why): void
    {
        if ($channel->status !== 'error') {
            $channel->update(['status' => 'error', 'status_note' => Str::limit($why, 480)]);
            Notifier::managers('Kanal '.$channel->name.' terputus', $why, route('channels.index'));
        }
    }

    /** Dipanggil tiap menit: pesan terjadwal, pesan tertinggal, dan percobaan ulang. */
    public static function runDue(): int
    {
        $n = 0;
        foreach (Message::where('status', 'scheduled')->where('scheduled_at', '<=', now())->orderBy('scheduled_at')->limit(200)->get() as $m) {
            self::afterSent($m->conversation, $m, $m->sender_type === 'user');
            self::deliver($m);
            $n++;
        }
        $stuck = Message::where('direction', 'out')->where('created_at', '>', now()->subDay())->where('attempts', '<', 4)->where(fn ($q) => $q
            ->where(fn ($x) => $x->where('status', 'queued')->where('created_at', '<', now()->subMinute()))
            ->orWhere(fn ($x) => $x->where('status', 'failed')->where('payload->retry', true)->where('updated_at', '<', now()->subMinutes(2))))->limit(100)->get();
        foreach ($stuck as $m) {
            self::deliver($m);
            $n++;
        }

        return $n;
    }

    /** Cari atau buat percakapan untuk menghubungi pelanggan lebih dulu. */
    public static function conversationFor(Contact $contact, Channel $channel): ?Conversation
    {
        $identity = ContactIdentity::where('contact_id', $contact->id)->where('channel_id', $channel->id)->first();
        if (! $identity) {
            $id = match ($channel->type) {
                'whatsapp', 'fonnte', 'wablas', 'twilio', 'zenziva' => $contact->phone,
                'email' => $contact->email,
                default => $channel->is_demo ? 'demo-'.$contact->id : null,
            };
            if (! $id) {
                return null;
            }
            $identity = ContactIdentity::firstOrCreate(['channel_id' => $channel->id, 'external_id' => $id], ['contact_id' => $contact->id, 'channel_type' => $channel->type]);
        }
        $kind = $channel->type === 'email' ? 'email' : 'dm';
        $c = Conversation::where('contact_id', $contact->id)->where('channel_id', $channel->id)->where('kind', $kind)->latest('id')->first();
        if ($c) {
            return $c;
        }

        return Conversation::create([
            'channel_id' => $channel->id, 'contact_id' => $contact->id, 'contact_identity_id' => $identity->id, 'kind' => $kind, 'team_id' => $channel->team_id,
            // Pesan otomatis tidak memenuhi inbox. Percakapan terbuka begitu pelanggan menjawab.
            'status' => 'resolved',
            // Belum ada pesan masuk, jadi jendela balasan dianggap tertutup untuk kanal yang memakainya.
            'window_expires_at' => ($channel->def()['window'] ?? null) ? now()->subMinute() : null,
        ])->fresh(['channel', 'contact', 'identity']);
    }
}
