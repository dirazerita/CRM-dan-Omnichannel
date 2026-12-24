<?php

namespace App\Voice;

use App\Models\Call;
use App\Models\CallQueue;
use App\Models\Channel;
use App\Models\Contact;
use App\Models\ContactIdentity;
use App\Models\Conversation;
use App\Models\LifecycleStage;
use App\Models\User;
use App\Support\Phone;
use App\Support\Tenant;
use Illuminate\Support\Facades\Http;

/** Kejadian panggilan WhatsApp dari webhook Meta, dan panggilan keluarnya. */
class WhatsAppCalls
{
    /** Isi "value" webhook kolom calls. */
    public static function event(Channel $ch, array $v): void
    {
        foreach ($v['calls'] ?? [] as $x) {
            $c = Call::where('external_id', $x['id'] ?? '-')->first();
            if (($x['event'] ?? '') === 'connect') {
                if (($x['direction'] ?? 'USER_INITIATED') === 'BUSINESS_INITIATED') {
                    $c?->update(['answer' => $x['session']['sdp'] ?? null]);
                } elseif (! $c) {
                    self::incoming($ch, $x, $v['contacts'][0] ?? []);
                }
            } elseif (($x['event'] ?? '') === 'terminate' && $c?->isLive()) {
                Switchboard::finish($c, ($x['status'] ?? '') === 'FAILED' ? 'Sambungan gagal' : null);
                if ($d = (int) ($x['duration'] ?? 0)) {
                    $c->refresh()->update(['duration' => $d]);
                }
            }
        }
        foreach ($v['statuses'] ?? [] as $s) {
            $c = Call::where('external_id', $s['id'] ?? '-')->first();
            match (strtoupper($s['status'] ?? '')) {
                'ACCEPTED' => $c && Switchboard::customerAnswered($c),
                'REJECTED' => $c?->isLive() && Switchboard::finish($c, 'Ditolak pelanggan'),
                default => null,
            };
        }
    }

    private static function incoming(Channel $ch, array $x, array $who): void
    {
        $id = (string) ($x['from'] ?? $x['from_user_id'] ?? '');
        [$contact, $identity] = self::person($ch, $id, $who['profile']['name'] ?? null);
        if ($contact->blocked_at) {
            return;
        }
        $conv = Conversation::where('channel_id', $ch->id)->where('contact_id', $contact->id)->where('kind', 'dm')->latest('id')->first();
        $conv ??= Conversation::create(['channel_id' => $ch->id, 'contact_id' => $contact->id, 'contact_identity_id' => $identity->id, 'kind' => 'dm', 'team_id' => $ch->team_id, 'last_preview' => 'Panggilan WhatsApp', 'last_message_at' => now()])->fresh();
        $c = Call::create(['direction' => 'in', 'kind' => 'whatsapp', 'provider' => $ch->is_demo ? 'demo' : 'whatsapp', 'channel_id' => $ch->id, 'conversation_id' => $conv->id, 'contact_id' => $contact->id, 'phone' => $contact->phone, 'external_id' => $x['id'], 'status' => 'queued', 'queued_at' => now(), 'is_simulated' => $ch->is_demo, 'offer' => $x['session']['sdp'] ?? null]);
        $c->step('Panggilan WhatsApp masuk ke '.$ch->name);
        $q = CallQueue::where('is_active', true)->find(Tenant::setting('voice.wa_queue')) ?? CallQueue::where('is_active', true)->orderBy('id')->first();
        if ($q) {
            Switchboard::enqueue($c, $q);
        }
    }

    /** @return array{0:Contact,1:ContactIdentity} */
    private static function person(Channel $ch, string $id, ?string $name): array
    {
        $i = ContactIdentity::where('channel_id', $ch->id)->where('external_id', $id)->first();
        if ($i) {
            return [$i->contact, $i];
        }
        $phone = preg_match('/^\d{8,15}$/', $id) ? Phone::normalize($id) : null;
        $c = ($phone ? Contact::where('phone', $phone)->first() : null) ?? Contact::create(['name' => $name ?: ($phone ? Phone::pretty($phone) : 'Pelanggan WhatsApp'), 'phone' => $phone, 'source' => $ch->type, 'lifecycle_stage_id' => LifecycleStage::orderBy('position')->value('id')]);

        return [$c, ContactIdentity::create(['contact_id' => $c->id, 'channel_id' => $ch->id, 'channel_type' => $ch->type, 'external_id' => $id])];
    }

    /** Telepon keluar. $offer adalah SDP dari browser petugas. */
    public static function outgoing(User $u, Conversation $conv, string $offer): Call
    {
        $ch = $conv->channel;
        abort_unless($ch->type === 'whatsapp', 422, 'Panggilan ini hanya untuk kanal WhatsApp resmi (Cloud API).');
        abort_if($conv->contact->blocked_at, 422, 'Kontak ini diblokir.');
        Switchboard::assertFree($u);
        $c = Call::create(['direction' => 'out', 'kind' => 'whatsapp', 'provider' => $ch->is_demo ? 'demo' : 'whatsapp', 'channel_id' => $ch->id, 'conversation_id' => $conv->id, 'contact_id' => $conv->contact_id, 'phone' => $conv->contact->phone, 'user_id' => $u->id, 'status' => 'ringing', 'is_simulated' => $ch->is_demo, 'offer' => $offer]);
        $leg = $c->legs()->create(['workspace_id' => $c->workspace_id, 'user_id' => $u->id, 'label' => $u->name, 'via' => 'browser', 'status' => 'joined', 'joined_at' => now()]);
        try {
            $c->update(['external_id' => Switchboard::gateway($c)->dialCustomer($c)]);
        } catch (\Throwable $e) {
            $leg->update(['status' => 'left', 'left_at' => now()]);
            $c->update(['status' => 'failed', 'ended_at' => now()]);
            throw $e;
        }
        $c->step('Menelepon '.$c->name().' lewat WhatsApp');

        return $c->fresh();
    }

    /** Catat jawaban izin telepon dari pelanggan. */
    public static function permission(Channel $ch, string $user, array $reply): string
    {
        $yes = ($reply['response'] ?? '') === 'accept';
        $until = ! empty($reply['is_permanent']) ? 'selalu' : (isset($reply['expiration_timestamp']) ? (int) $reply['expiration_timestamp'] : null);
        $i = ContactIdentity::where('channel_id', $ch->id)->where('external_id', $user)->first();
        $i?->update(['meta' => ['call_permission' => $yes ? $until : null] + ($i->meta ?? [])]);

        return ! $yes ? 'Pelanggan menolak ditelepon lewat WhatsApp' : 'Pelanggan mengizinkan ditelepon lewat WhatsApp'.(is_int($until) ? ' sampai '.waktu(\Carbon\Carbon::createFromTimestamp($until), 'j M Y H:i') : '');
    }

    /** Nyalakan atau matikan tombol telepon di profil WhatsApp bisnis. */
    public static function enable(Channel $ch, bool $on): void
    {
        abort_if($ch->is_demo, 422, 'Kanal latihan selalu menerima panggilan latihan.');
        $r = Http::withToken((string) $ch->cred('access_token'))->timeout(15)->post('https://graph.facebook.com/'.config('omni.graph_version').'/'.$ch->cred('phone_number_id').'/settings', ['calling' => ['status' => $on ? 'ENABLED' : 'DISABLED', 'callback_permission_status' => $on ? 'ENABLED' : 'DISABLED']]);
        abort_unless($r->successful(), 422, 'Meta menolak: '.($r->json('error.error_user_msg') ?? $r->json('error.message') ?? 'kode '.$r->status()));
        $ch->putState(['calling' => $on]);
    }
}
