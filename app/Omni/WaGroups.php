<?php

namespace App\Omni;

use App\Models\Channel;
use App\Models\Contact;
use App\Models\ContactIdentity;
use App\Models\Conversation;
use App\Models\WaGroup;
use App\Services\Notifier;
use Illuminate\Support\Str;

/** Grup WhatsApp resmi. Hanya nomor berstatus Official Business Account yang bisa membuatnya. */
class WaGroups
{
    public static function create(Channel $ch, string $subject, ?string $about, bool $approval): WaGroup
    {
        $g = WaGroup::create(['channel_id' => $ch->id, 'subject' => $subject, 'description' => $about, 'approval' => $approval]);
        if ($ch->is_demo) {
            $g->update(['external_id' => 'demo-grup-'.Str::random(8), 'status' => 'active', 'invite_link' => 'https://chat.whatsapp.com/CONTOH-DEMO', 'members' => []]);
            self::conversation($g);

            return $g;
        }
        try {
            $r = $ch->driver()->graph('POST', $ch->cred('phone_number_id').'/groups', array_filter(['messaging_product' => 'whatsapp', 'subject' => $subject, 'description' => $about, 'join_approval_mode' => $approval ? 'approval_required' : 'auto_approve']));
        } catch (\Throwable $e) {
            $g->update(['status' => 'failed', 'error' => Str::limit($e->getMessage(), 240)]);
            throw $e;
        }
        // Tautan undangan menyusul lewat webhook.
        $g->update(['request_id' => $r['request_id'] ?? null, 'external_id' => $r['id'] ?? $r['group_id'] ?? null]);

        return $g;
    }

    public static function resetLink(WaGroup $g): void
    {
        if (! $g->channel->is_demo) {
            $r = $g->channel->driver()->graph('POST', $g->external_id.'/invite_link', ['messaging_product' => 'whatsapp']);
            $g->update(['invite_link' => $r['invite_link'] ?? $g->invite_link]);
        }
    }

    public static function kick(WaGroup $g, string $user): void
    {
        if (! $g->channel->is_demo) {
            $g->channel->driver()->graph('DELETE', $g->external_id.'/participants', ['messaging_product' => 'whatsapp', 'participants' => [['user' => $user]]]);
        }
        $g->update(['members' => array_values(array_filter($g->members ?? [], fn ($m) => $m['id'] !== $user))]);
    }

    public static function delete(WaGroup $g): void
    {
        if (! $g->channel->is_demo && $g->external_id && $g->status === 'active') {
            $g->channel->driver()->graph('DELETE', $g->external_id);
        }
        $g->update(['status' => 'deleted']);
    }

    /** Grup tampil di inbox sebagai satu percakapan dengan kontak bernama grup itu. */
    public static function conversation(WaGroup $g): Conversation
    {
        $k = $g->contact ?? Contact::create(['name' => $g->subject, 'source' => 'whatsapp', 'is_group' => true]);
        $g->contact_id === $k->id || $g->update(['contact_id' => $k->id]);
        $id = ContactIdentity::firstOrCreate(['channel_id' => $g->channel_id, 'external_id' => $g->external_id], ['contact_id' => $k->id, 'channel_type' => 'whatsapp']);

        return Conversation::firstOrCreate(['channel_id' => $g->channel_id, 'contact_id' => $k->id, 'kind' => 'group'], ['contact_identity_id' => $id->id, 'team_id' => $g->channel->team_id, 'subject' => $g->subject, 'bot_active' => false]);
    }

    /** Pesan anggota grup masuk ke percakapan grup, dengan nama pengirimnya. */
    public static function wrap(Channel $ch, string $groupId, InboundMessage $in): InboundMessage
    {
        $g = WaGroup::firstOrCreate(['channel_id' => $ch->id, 'external_id' => $groupId], ['subject' => 'Grup WhatsApp', 'status' => 'active']);
        self::conversation($g);
        $who = $in->name ?: ($in->phone ?: 'Anggota');
        self::member($g, $in->userId, $in->name);
        $in->payload['author'] = ['id' => $in->userId, 'name' => $who];
        $in->userId = $groupId;
        $in->kind = 'group';
        $in->phone = null;
        $in->name = $g->subject;
        $in->meta = [];

        return $in;
    }

    private static function member(WaGroup $g, string $id, ?string $name): void
    {
        $list = collect($g->members ?? [])->keyBy('id');
        if ($list->has($id) && (! $name || ($list[$id]['name'] ?? null) === $name)) {
            return;
        }
        $list[$id] = ['id' => $id, 'name' => $name ?? $list[$id]['name'] ?? null];
        $g->update(['members' => $list->values()->all()]);
    }

    public static function event(Channel $ch, array $groups): void
    {
        foreach ($groups as $x) {
            $g = WaGroup::where('channel_id', $ch->id)->where(fn ($q) => $q->where('external_id', $x['group_id'] ?? '-')->orWhere('request_id', $x['request_id'] ?? '-'))->first();
            if (! $g) {
                continue;
            }
            $error = $x['errors'][0] ?? null;
            $error = $error ? Str::limit($error['error_data']['details'] ?? $error['message'] ?? $error['title'] ?? 'Gagal', 240) : null;
            switch ($x['type'] ?? '') {
                case 'group_create':
                    if ($error) {
                        $g->update(['status' => 'failed', 'error' => $error]);
                        Notifier::managers('Grup '.$g->subject.' gagal dibuat', $error, route('wa-groups.index'));
                        break;
                    }
                    $g->update(['external_id' => $x['group_id'], 'status' => 'active', 'invite_link' => $x['invite_link'] ?? $g->invite_link, 'error' => null]);
                    self::conversation($g->fresh());
                    break;
                case 'group_delete': $error ? $g->update(['error' => $error]) : $g->update(['status' => 'deleted']);
                    break;
                case 'group_suspend': $g->update(['status' => 'suspended']);
                    break;
                case 'group_suspend_cleared': $g->update(['status' => 'active']);
                    break;
                case 'group_participants_add':
                    foreach ($x['added_participants'] ?? [] as $p) {
                        self::member($g->fresh(), (string) ($p['wa_id'] ?? $p['input'] ?? ''), ContactIdentity::where('channel_id', $ch->id)->where('external_id', $p['wa_id'] ?? '-')->first()?->contact?->name);
                    }
                    break;
                case 'group_participants_remove':
                    $gone = collect($x['removed_participants'] ?? [])->flatMap(fn ($p) => array_values($p))->map(fn ($v) => ltrim((string) $v, '+'))->all();
                    $g->update(['members' => array_values(array_filter($g->members ?? [], fn ($m) => ! in_array($m['id'], $gone, true)))]);
                    break;
                case 'group_settings_update':
                    if (! empty($x['group_subject']['update_successful'])) {
                        $g->update(['subject' => mb_substr($x['group_subject']['text'], 0, 128)]);
                        $g->contact?->update(['name' => $g->subject]);
                    }
                    break;
            }
        }
    }
}
