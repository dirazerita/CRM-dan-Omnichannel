<?php

namespace App\Omni;

use App\Models\Channel;
use App\Models\Contact;
use App\Models\ContactIdentity;
use App\Models\Conversation;
use App\Models\LifecycleStage;
use App\Models\Message;
use App\Services\Attribution;
use App\Services\BotDispatcher;
use App\Services\Campaigns;
use App\Services\EventBus;
use App\Services\Notifier;
use App\Services\Router;
use App\Services\Sequences;
use App\Services\Sla;
use App\Support\Phone;
use App\Support\Tenant;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/** Semua pesan masuk dari kanal mana pun melewati kelas ini. */
class Inbound
{
    public static function process(Channel $channel, iterable $items): int
    {
        return Tenant::run($channel->workspace_id, function () use ($channel, $items) {
            $n = 0;
            foreach ($items as $i) {
                match (true) {
                    $i instanceof InboundMessage => self::message($channel, $i),
                    $i instanceof InboundStatus => self::status($channel, $i),
                    $i instanceof InboundReaction => self::reaction($channel, $i),
                };
                $n++;
            }

            return $n;
        });
    }

    public static function message(Channel $channel, InboundMessage $in): ?Message
    {
        if ($in->userId === '') {
            return null;
        }
        if ($in->isEcho) {
            return self::echo($channel, $in);
        }
        if ($in->externalId && Message::where('channel_id', $channel->id)->where('external_id', $in->externalId)->exists()) {
            return null;
        }

        try {
            [$message, $c, $isNewConversation, $isNewContact] = DB::transaction(function () use ($channel, $in) {
                [$contact, $identity, $newContact] = self::resolveContact($channel, $in);
                if ($contact->blocked_at) {
                    return [null, null, false, false];
                }
                [$c, $new] = self::resolveConversation($channel, $contact, $identity, $in);
                $m = self::store($c, $channel, $in, 'in');
                self::touch($c, $contact, $channel, $m, $in);

                return [$m, $c, $new, $newContact];
            });
        } catch (UniqueConstraintViolationException) {
            return null; // Webhook yang sama dikirim dua kali.
        }
        if (! $message) {
            return null;
        }

        Media::fetch($message, $channel);
        if (isset($message->payload['form_token'])) {
            WaForms::received($c, $message);
        }
        if ($in->kind === 'group') {
            Notifier::conversation($c, $c->contact->name, $message->preview());

            return $message;
        }
        Transcripts::write($message);
        $contact = $c->contact;
        if ($isNewContact) {
            self::enrich($channel, $contact, $c);
            EventBus::fire('contact.created', ['contact' => $contact, 'conversation' => $c]);
        }
        Campaigns::markReplied($contact, $message);
        Sequences::stopOnReply($contact);
        if ($in->referral) {
            Attribution::fromReferral($contact, $c, $in->referral);
        }
        if (self::optOut($contact, $c, $message)) {
            return $message;
        }
        if ($isNewConversation) {
            EventBus::fire('conversation.opened', ['conversation' => $c, 'message' => $message]);
        }
        EventBus::fire($in->kind === 'comment' ? 'comment.received' : 'message.received', ['conversation' => $c->fresh(), 'message' => $message]);

        $c = $c->fresh(['channel', 'contact', 'identity']);
        $handled = BotDispatcher::handle($c, $message, $isNewConversation);
        if (! $handled) {
            Router::assignAutomatically($c);
            Notifier::conversation($c, $contact->name.' di '.$channel->name, $message->preview());
        }

        return $message;
    }

    /** Simpan chat lama apa adanya: tanpa bot, tanpa pemberitahuan, tanpa tanda belum dibaca. */
    public static function archive(Channel $channel, InboundMessage $in): bool
    {
        if ($in->userId === '' || ! $in->externalId || Message::where('channel_id', $channel->id)->where('external_id', $in->externalId)->exists()) {
            return false;
        }
        [$contact, $identity] = self::resolveContact($channel, $in);
        $c = Conversation::where('channel_id', $channel->id)->where('contact_id', $contact->id)->where('kind', 'dm')->oldest('id')->first()
            ?? Conversation::create(['channel_id' => $channel->id, 'contact_id' => $contact->id, 'contact_identity_id' => $identity->id, 'kind' => 'dm', 'team_id' => $channel->team_id, 'status' => 'resolved', 'resolved_at' => $in->at ?? now(), 'bot_active' => false]);
        $m = self::store($c, $channel, $in, $in->isEcho ? 'out' : 'in');
        $at = $in->at ?? now();
        $m->timestamps = false;
        $m->forceFill(['created_at' => $at, 'updated_at' => $at, 'payload' => array_merge($m->payload ?? [], ['via' => 'riwayat'])])->save();
        if (! $c->last_message_at || $c->last_message_at->lt($at)) {
            $c->update(['last_message_at' => $at, 'last_preview' => $m->preview(), 'last_direction' => $m->direction] + ($in->isEcho ? [] : ['last_inbound_at' => $at]));
        }

        return true;
    }

    /** @return array{0:Contact,1:ContactIdentity,2:bool} */
    private static function resolveContact(Channel $channel, InboundMessage $in): array
    {
        $ids = array_filter([$in->userId, $in->meta['bsuid'] ?? null]);
        $identity = ContactIdentity::where('channel_id', $channel->id)->whereIn('external_id', $ids)->first();
        $contact = $identity?->contact;
        $new = false;
        if (! $contact && ($p = $in->phone)) {
            $contact = Contact::where('phone', Phone::normalize($p))->first();
        }
        if (! $contact && $in->email) {
            $contact = Contact::where('email', mb_strtolower($in->email))->first();
        }
        if (! $contact) {
            $contact = Contact::create([
                'name' => $in->name ?: ($in->username ?: ($in->phone ? Phone::pretty($in->phone) : 'Pelanggan '.$channel->def()['short'])),
                'phone' => $in->phone, 'email' => $in->email, 'source' => $channel->type, 'lifecycle_stage_id' => LifecycleStage::orderBy('position')->value('id'),
            ]);
            $new = true;
        }
        $identity ??= ContactIdentity::create(['contact_id' => $contact->id, 'channel_id' => $channel->id, 'channel_type' => $channel->type, 'external_id' => $in->userId, 'username' => $in->username, 'meta' => $in->meta ?: null]);
        if ($in->username && $identity->username !== $in->username) {
            $identity->update(['username' => $in->username]);
        }
        if (! $contact->phone && $in->phone) {
            $contact->update(['phone' => $in->phone]);
        }

        return [$contact, $identity, $new];
    }

    /** @return array{0:Conversation,1:bool} */
    private static function resolveConversation(Channel $channel, Contact $contact, ContactIdentity $identity, InboundMessage $in): array
    {
        $q = Conversation::where('channel_id', $channel->id)->where('contact_id', $contact->id)->where('kind', $in->kind);
        if ($in->kind === 'email') {
            $refs = $in->meta['references'] ?? [];
            $id = $refs ? Message::where('channel_id', $channel->id)->whereIn('external_id', $refs)->value('conversation_id') : null;
            $c = $id ? Conversation::find($id) : null;
        } elseif ($in->kind === 'comment' || $in->kind === 'review') {
            $c = (clone $q)->where('external_id', $in->threadId)->latest('id')->first();
        } else {
            $c = (clone $q)->latest('id')->first();
            $hours = (int) Tenant::setting('inbox.reopen_hours', 48);
            if ($c && $c->status === 'resolved' && $c->resolved_at?->lt(now()->subHours($hours))) {
                $c = null;
            }
        }
        if ($c) {
            if ($c->status !== 'open') {
                $wasResolved = $c->status === 'resolved';
                $c->fill(['status' => 'open', 'snoozed_until' => null, 'reopen_count' => $c->reopen_count + ($wasResolved && $c->resolved_at ? 1 : 0), 'resolved_at' => null, 'resolved_by_ai' => false]);
                if ($wasResolved) {
                    $c->bot_active = ! $c->assignee_id && self::botWanted($channel);
                }
                $c->save();
            }

            return [$c, false];
        }

        return [Conversation::create([
            'channel_id' => $channel->id, 'contact_id' => $contact->id, 'contact_identity_id' => $identity->id, 'kind' => $in->kind, 'external_id' => $in->threadId,
            'subject' => $in->subject, 'team_id' => $channel->team_id, 'bot_active' => self::botWanted($channel), 'referral' => $in->referral,
        ])->fresh(), true];
    }

    private static function botWanted(Channel $channel): bool
    {
        if (! empty($channel->def()['no_bot'])) {
            return false;
        }
        $agent = $channel->aiAgent;
        // Sebagian chat bisa sengaja diberikan ke manusia untuk membandingkan hasil.
        $ai = $agent && $agent->is_active && random_int(1, 100) <= $agent->traffic_percent;

        return $ai || $channel->flow_id !== null;
    }

    private static function store(Conversation $c, Channel $channel, InboundMessage $in, string $direction): Message
    {
        $files = [];
        foreach ($in->attachments as $a) {
            if (isset($a['raw'])) {
                $files[] = Media::store($a['raw'], $a['name'] ?? null, $a['mime'] ?? null, $channel->workspace_id);
            } else {
                $files[] = $a;
            }
        }
        $m = new Message([
            'conversation_id' => $c->id, 'channel_id' => $channel->id, 'direction' => $direction, 'sender_type' => $direction === 'in' ? 'contact' : 'user', 'type' => $in->type,
            'body' => $in->text !== null ? mb_substr($in->text, 0, 20000) : null, 'attachments' => $files ?: null, 'payload' => $in->payload ?: null, 'external_id' => $in->externalId,
            'reply_to_id' => $in->replyTo ? Message::where('channel_id', $channel->id)->where('external_id', $in->replyTo)->value('id') : null,
            'status' => $direction === 'in' ? 'received' : 'sent', 'is_simulated' => $channel->is_demo && $channel->type !== 'webchat', 'sent_at' => $in->at ?? now(),
        ]);
        $m->save();

        return $m;
    }

    private static function touch(Conversation $c, Contact $contact, Channel $channel, Message $m, InboundMessage $in): void
    {
        $window = $channel->def()['window'] ?? null;
        $c->fill([
            'last_preview' => $m->preview(), 'last_direction' => 'in', 'last_message_at' => now(), 'last_inbound_at' => now(), 'unread_count' => $c->unread_count + 1,
            'waiting_since' => $c->waiting_since ?? now(), 'window_expires_at' => $window ? ($in->at ?? now())->copy()->addHours($window) : null,
        ]);
        if ($in->referral && ! $c->referral) {
            $c->referral = $in->referral;
        }
        if (($mood = \App\Services\Sentiment::of((string) $m->body)) !== 'netral') {
            $c->sentiment = $mood;
        }
        Sla::startWaiting($c);
        $c->save();
        $contact->fill(['last_inbound_at' => now()]);
        if ($in->kind !== 'group' && ! $contact->phone && Tenant::setting('inbox.capture_phone', true) && ($found = Phone::find($in->text)) && ! Contact::where('phone', $found)->exists()) {
            $contact->phone = $found;
        }
        $contact->save();
        $channel->update(['last_inbound_at' => now()]);
        $c->setRelation('contact', $contact);
        $c->setRelation('channel', $channel);
    }

    private static function enrich(Channel $channel, Contact $contact, Conversation $c): void
    {
        if ($channel->is_demo || ! in_array($channel->type, ['messenger', 'instagram', 'line'], true)) {
            return;
        }
        try {
            $p = $channel->driver()->profile($c->identity->external_id);
            if (! empty($p['name'])) {
                $contact->update(['name' => $p['name']]);
            }
            if (! empty($p['username'])) {
                $c->identity->update(['username' => $p['username'], 'meta' => array_filter(['followers' => $p['followers'] ?? null])]);
            }
            if (! empty($p['avatar'])) {
                $r = \App\Support\SafeHttp::to($p['avatar'])->get($p['avatar']);
                if ($r->ok()) {
                    $contact->update(['avatar_path' => Media::store($r->body(), null, $r->header('Content-Type'), $contact->workspace_id)['path']]);
                }
            }
        } catch (\Throwable $e) {
            report($e);
        }
    }

    private static function optOut(Contact $contact, Conversation $c, Message $m): bool
    {
        $word = mb_strtoupper(trim((string) $m->body));
        $stop = collect(explode(',', (string) Tenant::setting('campaign.stop_words', 'STOP,BERHENTI,UNSUBSCRIBE')))->map(fn ($w) => mb_strtoupper(trim($w)))->filter()->all();
        if (in_array($word, $stop, true) && ! $contact->opted_out_at) {
            $contact->update(['opted_out_at' => now()]);
            Sequences::stopAll($contact, 'berhenti berlangganan');
            Router::system($c, 'Pelanggan berhenti menerima pesan promosi');
            Outbound::send($c, ['body' => Tenant::setting('campaign.stop_reply', 'Baik, Anda tidak akan menerima pesan promosi lagi. Ketik MULAI bila berubah pikiran.')], ['sender_type' => 'system']);
            EventBus::fire('contact.opted_out', ['contact' => $contact, 'conversation' => $c]);

            return true;
        }
        if ($word === 'MULAI' && $contact->opted_out_at) {
            $contact->update(['opted_out_at' => null]);
            Router::system($c, 'Pelanggan kembali berlangganan');
        }

        return false;
    }

    /** Pesan yang diketik dari aplikasi asli (WhatsApp Business, Messenger, TikTok). */
    private static function echo(Channel $channel, InboundMessage $in): ?Message
    {
        if ($in->echoOf && ($own = Message::where('uuid', $in->echoOf)->first())) {
            $own->external_id ??= $in->externalId;
            $own->save();

            return $own;
        }
        if (! $in->externalId || Message::where('channel_id', $channel->id)->where('external_id', $in->externalId)->exists()) {
            return null;
        }
        // Echo bisa tiba sebelum jawaban API kirim tersimpan; cocokkan dengan pesan yang baru saja dikirim.
        $identity = ContactIdentity::where('channel_id', $channel->id)->where('external_id', $in->userId)->first();
        if ($identity) {
            $pending = Message::where('channel_id', $channel->id)->where('direction', 'out')->whereNull('external_id')->where('body', $in->text)->where('created_at', '>', now()->subMinutes(2))
                ->whereHas('conversation', fn ($q) => $q->where('contact_id', $identity->contact_id))->first();
            if ($pending) {
                $pending->update(['external_id' => $in->externalId]);

                return $pending;
            }
        }
        [$contact, $identity] = self::resolveContact($channel, $in);
        [$c] = self::resolveConversation($channel, $contact, $identity, $in);
        try {
            $m = self::store($c, $channel, $in, 'out');
        } catch (UniqueConstraintViolationException) {
            return null;
        }
        $m->update(['payload' => array_merge($m->payload ?? [], ['via' => 'app'])]);
        Outbound::afterSent($c, $m, true);
        Media::fetch($m, $channel);

        return $m;
    }

    private static function status(Channel $channel, InboundStatus $s): void
    {
        $rank = ['queued' => 0, 'sent' => 1, 'delivered' => 2, 'read' => 3];
        $apply = function (Message $m) use ($s, $rank) {
            if ($s->status === 'failed') {
                $m->update(['status' => 'failed', 'error' => $s->error ?? 'Gagal dikirim']);
                Campaigns::syncRecipient($m);

                return;
            }
            if (($rank[$s->status] ?? 0) <= ($rank[$m->status] ?? 0) && $m->status !== 'failed') {
                return;
            }
            $m->fill(['status' => $s->status, 'error' => null]);
            if (in_array($s->status, ['delivered', 'read'], true)) {
                $m->delivered_at ??= now();
            }
            if ($s->status === 'read') {
                $m->read_at ??= now();
            }
            $m->save();
            Campaigns::syncRecipient($m);
        };
        if ($s->externalId) {
            $m = Message::where('channel_id', $channel->id)->where('external_id', $s->externalId)->first();
            if (! $m && ! empty($s->meta['uuid'])) {
                $m = Message::where('uuid', $s->meta['uuid'])->first();
                $m?->update(['external_id' => $s->externalId]);
            }
            if ($m) {
                $apply($m);
            }
        } elseif ($s->watermarkMs && $s->userId) {
            $identity = ContactIdentity::where('channel_id', $channel->id)->where('external_id', $s->userId)->first();
            if ($identity) {
                Message::where('channel_id', $channel->id)->where('direction', 'out')->whereIn('status', ['sent', 'delivered'])->where('sent_at', '<=', \Carbon\Carbon::createFromTimestampMs($s->watermarkMs))
                    ->whereHas('conversation', fn ($q) => $q->where('contact_id', $identity->contact_id))->limit(200)->get()->each($apply);
            }
        }
        // Hitung pesan layanan WhatsApp bulan ini: 1.000 pertama gratis per nomor.
        if (! empty($s->meta['category'])) {
            $key = 'wa_'.$s->meta['category'].'_'.now()->format('Y_m');
            $channel->putState([$key => (int) ($channel->state[$key] ?? 0) + 1]);
        }
    }

    private static function reaction(Channel $channel, InboundReaction $r): void
    {
        $m = Message::where('channel_id', $channel->id)->where('external_id', $r->externalId)->first();
        if ($m) {
            $list = $m->reactions ?? [];
            if ($r->emoji) {
                $list['contact'] = $r->emoji;
            } else {
                unset($list['contact']);
            }
            $m->update(['reactions' => $list ?: null]);
        }
    }
}
