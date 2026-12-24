<?php

namespace App\Services;

use App\Models\Conversation;
use App\Models\Message;
use App\Models\Team;
use App\Models\User;
use App\Support\Tenant;
use Illuminate\Support\Facades\DB;

/** Pembagian percakapan ke agen: bergilir, beban paling ringan, atau ke agen terakhir. */
class Router
{
    public const STRATEGIES = ['manual' => 'Manual (masuk antrean bersama)', 'round_robin' => 'Bergilir', 'least_busy' => 'Agen dengan chat paling sedikit'];

    public static function assignAutomatically(Conversation $c): void
    {
        if ($c->assignee_id) {
            return;
        }
        $team = $c->team ?? $c->channel->team;
        if (! $c->team_id && $team) {
            $c->update(['team_id' => $team->id]);
        }
        $strategy = $team?->routing ?? Tenant::setting('routing.strategy', 'manual');
        if ($strategy === 'manual') {
            return;
        }
        if (Tenant::setting('routing.sticky', true)) {
            $last = $c->contact->owner_id ?: Conversation::where('contact_id', $c->contact_id)->where('id', '!=', $c->id)->whereNotNull('assignee_id')->latest('id')->value('assignee_id');
            if ($last && self::candidates($team)->contains('user_id', $last)) {
                self::assign($c, (int) $last, 'otomatis ke agen sebelumnya');

                return;
            }
        }
        $pool = self::skilled(self::candidates($team), $c);
        $pick = $strategy === 'least_busy' ? $pool->sortBy([['load', 'asc'], ['last_assigned_at', 'asc']])->first() : $pool->sortBy('last_assigned_at')->first();
        if ($pick) {
            self::assign($c, $pick->user_id, 'otomatis');
        }
    }

    /** Agen yang aktif, sedang online, dan belum mencapai batas chat. */
    public static function candidates(?Team $team)
    {
        $load = Conversation::where('status', 'open')->whereNotNull('assignee_id')->groupBy('assignee_id')->select('assignee_id', DB::raw('count(*) as n'))->pluck('n', 'assignee_id');

        return DB::table('workspace_user')->leftJoin('roles', 'roles.id', '=', 'workspace_user.role_id')
            ->where('workspace_user.workspace_id', Tenant::id())->where('is_active', true)->where('availability', 'online')->where('roles.key', '!=', 'viewer')
            ->when($team, fn ($q) => $q->whereIn('user_id', $team->users()->pluck('users.id')))
            ->when(! $team, fn ($q) => $q->whereIn('roles.key', ['agent', 'sales']))
            ->get(['user_id', 'max_chats', 'last_assigned_at', 'skills'])
            ->map(function ($r) use ($load) {
                $r->load = (int) ($load[$r->user_id] ?? 0);

                return $r;
            })->filter(fn ($r) => ! $r->max_chats || $r->load < $r->max_chats)->values();
    }

    /** Utamakan agen yang keahliannya disebut di chat, label, atau nama kanal. Bila tidak ada yang cocok, semua agen ikut. */
    private static function skilled($pool, Conversation $c)
    {
        $text = implode(' ', [(string) $c->messages()->where('direction', 'in')->latest('id')->value('body'), $c->channel->name, $c->contact->tags->pluck('name')->implode(' ')]);
        $fit = $pool->filter(fn ($r) => collect(json_decode((string) $r->skills, true) ?: [])->contains(fn ($s) => Automation::containsWord($text, (string) $s)));

        return $fit->isNotEmpty() ? $fit : $pool;
    }

    public static function assign(Conversation $c, ?int $userId, string $how = ''): void
    {
        if ($c->assignee_id === $userId) {
            return;
        }
        $c->update(['assignee_id' => $userId, 'bot_active' => $userId ? false : $c->bot_active, 'bot_state' => $userId ? null : $c->bot_state]);
        $c->setRelation('assignee', $userId ? User::find($userId) : null);
        self::system($c, $userId ? 'Ditugaskan ke '.$c->assignee->name.($how ? ' ('.$how.')' : '') : 'Penugasan dilepas');
        if ($userId) {
            DB::table('workspace_user')->where('workspace_id', Tenant::id())->where('user_id', $userId)->update(['last_assigned_at' => now()]);
            if ($userId !== auth()->id()) {
                Notifier::send($userId, 'Percakapan baru untuk Anda', $c->contact->name.': '.$c->last_preview, route('inbox', ['c' => $c->id]));
            }
            EventBus::fire('conversation.assigned', ['conversation' => $c]);
        }
    }

    /** Catatan kejadian di dalam percakapan. */
    public static function system(Conversation $c, string $text): Message
    {
        return Message::create(['conversation_id' => $c->id, 'channel_id' => $c->channel_id, 'direction' => 'system', 'sender_type' => 'system', 'user_id' => auth()->id(), 'type' => 'system', 'body' => $text, 'status' => 'sent']);
    }
}
