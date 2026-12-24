<?php

namespace App\Services;

use App\Models\Conversation;
use App\Models\User;
use App\Models\UserNotification;
use App\Support\Tenant;
use Illuminate\Support\Facades\DB;
use Minishlink\WebPush\Subscription;
use Minishlink\WebPush\WebPush;

/** Notifikasi di dalam aplikasi dan web push ke HP atau laptop, dan ke aplikasi Android dan iOS. */
class Notifier
{
    public static function send(User|int|null $user, string $title, ?string $body = null, ?string $url = null, string $type = 'info'): void
    {
        $id = $user instanceof User ? $user->id : $user;
        if (! $id) {
            return;
        }
        UserNotification::create(['user_id' => $id, 'title' => mb_substr($title, 0, 200), 'body' => $body ? mb_substr($body, 0, 250) : null, 'url' => $url, 'type' => $type]);
        self::push([$id], $title, $body, $url);
    }

    /** Beri tahu orang yang perlu membalas percakapan ini. */
    public static function conversation(Conversation $c, string $title, string $body): void
    {
        $ids = $c->assignee_id ? [$c->assignee_id] : ($c->team_id
            ? DB::table('team_user')->where('team_id', $c->team_id)->pluck('user_id')->all()
            : Tenant::get()->activeUsers()->pluck('users.id')->all());
        self::push(array_slice($ids, 0, 50), $title, $body, route('inbox', ['c' => $c->id]));
    }

    public static function managers(string $title, ?string $body = null, ?string $url = null, string $type = 'warning'): void
    {
        $ids = DB::table('workspace_user')->join('roles', 'roles.id', '=', 'workspace_user.role_id')->where('workspace_user.workspace_id', Tenant::id())
            ->where('workspace_user.is_active', true)->whereIn('roles.key', ['owner', 'admin', 'supervisor'])->pluck('user_id');
        foreach ($ids as $id) {
            self::send($id, $title, $body, $url, $type);
        }
    }

    public static function push(array $userIds, string $title, ?string $body, ?string $url, array $app = []): void
    {
        $userIds && AppPush::send($userIds, $app + ['kind' => 'kabar', 'title' => $title, 'body' => $body, 'chat' => preg_match('/[?&]c=(\d+)/', (string) $url, $m) ? $m[1] : null]);
        if (! config('services.vapid.public') || ! config('services.vapid.private') || ! $userIds) {
            return;
        }
        $subs = DB::table('push_subscriptions')->whereIn('user_id', $userIds)->get();
        if ($subs->isEmpty()) {
            return;
        }
        $job = function () use ($subs, $title, $body, $url) {
            try {
                $wp = new WebPush(['VAPID' => ['subject' => config('app.url'), 'publicKey' => config('services.vapid.public'), 'privateKey' => config('services.vapid.private')]]);
                foreach ($subs as $s) {
                    $wp->queueNotification(Subscription::create(['endpoint' => $s->endpoint, 'keys' => ['p256dh' => $s->p256dh, 'auth' => $s->auth]]), json_encode(['title' => $title, 'body' => $body, 'url' => $url]));
                }
                foreach ($wp->flush() as $r) {
                    if ($r->isSubscriptionExpired()) {
                        DB::table('push_subscriptions')->where('endpoint_hash', hash('sha256', $r->getEndpoint()))->delete();
                    }
                }
            } catch (\Throwable $e) {
                report($e);
            }
        };
        app()->runningInConsole() ? $job() : defer($job)->always();
    }
}
