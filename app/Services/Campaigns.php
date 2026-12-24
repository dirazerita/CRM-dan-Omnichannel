<?php

namespace App\Services;

use App\Models\Campaign;
use App\Models\CampaignRecipient;
use App\Models\Channel;
use App\Models\Contact;
use App\Models\Message;
use App\Omni\Outbound;
use App\Support\Template;
use App\Support\Tenant;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;

/** Broadcast: pilih penerima, kirim bertahap, lacak hasil, dan pindah kanal bila gagal. */
class Campaigns
{
    public static function audience(Campaign $c): Builder
    {
        $q = match ($c->audience) {
            'segment' => $c->segment?->contactsQuery() ?? Contact::whereRaw('1=0'),
            'tag' => Contact::whereHas('tags', fn ($t) => $t->where('tags.id', $c->tag_id)),
            'list' => Contact::whereIn('id', $c->audience_ids ?? []),
            default => Contact::query(),
        };

        return $q->where('is_group', false)->whereNull('opted_out_at')->whereNull('blocked_at');
    }

    private static function reachable(Builder $q, ?Channel $ch): Builder
    {
        return match ($ch?->type) {
            null => $q->whereRaw('1=0'),
            'whatsapp', 'fonnte', 'wablas', 'twilio', 'zenziva' => $q->whereNotNull('phone'),
            'email', 'microsoft365' => $q->whereNotNull('email'),
            default => $q->whereHas('identities', fn ($i) => $i->where('channel_id', $ch->id)),
        };
    }

    /** Perkiraan sebelum kirim: total, terjangkau, dan biaya. */
    public static function estimate(Campaign $c): array
    {
        $total = self::audience($c)->count();
        $reach = self::reachable(self::audience($c), $c->channel)->count();
        $fallback = $c->fallbackChannel ? self::reachable(self::audience($c), $c->fallbackChannel)->count() : 0;
        $price = match (true) {
            $c->channel?->type === 'whatsapp' => (float) Tenant::setting('cost.wa_'.strtolower($c->template?->category ?? 'marketing'), 0),
            in_array($c->channel?->type, ['twilio', 'zenziva'], true) => (float) Tenant::setting('cost.sms', 0),
            default => 0,
        };

        return ['total' => $total, 'reachable' => $reach, 'fallback' => $fallback, 'cost' => $reach * $price, 'price' => $price, 'minutes' => (int) ceil($reach / max(1, $c->per_minute))];
    }

    public static function launch(Campaign $c): int
    {
        $n = 0;
        if ($why = \App\Support\Quota::block('broadcast', self::reachable(self::audience($c), $c->channel)->count())) {
            $c->update(['status' => 'draft', 'scheduled_at' => null]);
            Notifier::managers('Broadcast '.$c->name.' tidak dikirim', $why, route('campaigns.show', $c));
            throw \Illuminate\Validation\ValidationException::withMessages(['campaign' => $why]);
        }
        self::reachable(self::audience($c), $c->channel)->select('contacts.id')->chunkById(500, function ($rows) use ($c, &$n) {
            $now = now();
            CampaignRecipient::insertOrIgnore($rows->map(fn ($r) => ['campaign_id' => $c->id, 'contact_id' => $r->id, 'variant' => $c->split_b > 0 && random_int(1, 100) <= $c->split_b ? 'B' : 'A', 'click_code' => Str::random(12), 'created_at' => $now, 'updated_at' => $now])->all());
            $n += $rows->count();
        }, 'contacts.id', 'id');
        $c->update(['status' => 'sending', 'started_at' => $c->started_at ?? now()]);

        return $n;
    }

    /** Dipanggil tiap menit. */
    public static function run(): int
    {
        foreach (Campaign::where('status', 'scheduled')->where('scheduled_at', '<=', now())->get() as $c) {
            try {
                self::launch($c);
            } catch (\Illuminate\Validation\ValidationException) {
                // Pengelola sudah diberi tahu alasannya.
            }
        }
        $n = 0;
        foreach (Campaign::where('status', 'sending')->with('channel', 'template', 'fallbackChannel')->get() as $c) {
            if (Quiet::active() && Tenant::setting('campaign.respect_quiet', true)) {
                continue;
            }
            $batch = $c->recipients()->where('status', 'pending')->with('contact')->orderBy('id')->limit(max(1, $c->per_minute))->get();
            foreach ($batch as $r) {
                self::deliver($c, $r);
                $n++;
            }
            if ($c->recipients()->where('status', 'pending')->doesntExist()) {
                $c->update(['status' => 'done', 'finished_at' => now()]);
                if ($c->user_id) {
                    Notifier::send($c->user_id, 'Broadcast '.$c->name.' selesai', $c->recipients()->whereIn('status', ['sent', 'delivered', 'read'])->count().' terkirim, '.$c->recipients()->where('status', 'failed')->count().' gagal', route('campaigns.show', $c));
                }
            }
        }

        return $n;
    }

    public static function deliver(Campaign $c, CampaignRecipient $r, bool $fallback = false): void
    {
        $contact = $r->contact;
        if (! $contact->canReceiveMarketing()) {
            $r->update(['status' => 'skipped', 'error' => 'Berhenti berlangganan']);

            return;
        }
        $channel = $fallback ? $c->fallbackChannel : $c->channel;
        $conv = $channel ? Outbound::conversationFor($contact, $channel) : null;
        if (! $conv) {
            $r->update(['status' => 'failed', 'error' => 'Tidak punya alamat di kanal ini']);

            return;
        }
        $link = $c->link_url ? url('/k/'.$r->click_code) : '';
        $ctx = ['contact' => $contact, 'conversation' => $conv];
        $vars = ['link' => $link];
        $payload = [];
        $t = $fallback ? null : $c->template;
        if ($t && $channel->type === 'whatsapp') {
            $v = array_map(fn ($x) => Template::render((string) $x, $ctx, $vars), array_values($c->variables ?? []));
            $x = $t->message($v, $c->media_path && in_array($t->header_type, ['IMAGE', 'VIDEO', 'DOCUMENT'], true) ? ['header_media' => asset('storage/'.$c->media_path)] : []);
            $body = $x['body'];
            $payload = $x['payload'];
        } else {
            $body = Template::render($r->variant === 'B' && $c->body_b ? $c->body_b : ($c->body ?: $c->template?->render(array_map(fn ($x) => Template::render((string) $x, $ctx, $vars), array_values($c->variables ?? [])))), $ctx, $vars);
            if ($link && ! str_contains($body, $link) && ! in_array($channel->type, ['email', 'microsoft365'], true)) {
                $body .= "\n\n".$link;
            }
        }
        if (in_array($channel->type, ['email', 'microsoft365'], true)) {
            $unsub = url('/berhenti/'.$r->click_code);
            $payload['subject'] = Template::render($c->subject ?: $c->name, $ctx, $vars);
            $payload['unsubscribe_url'] = $unsub;
            $html = Str::markdown($body, ['html_input' => 'escape', 'allow_unsafe_links' => false]);
            $payload['html'] = '<div style="font-family:Arial,sans-serif;font-size:15px;line-height:1.6;max-width:600px">'.$html.($link && ! str_contains($body, $link) ? '<p><a href="'.$link.'">Buka tautan</a></p>' : '')
                .'<p style="color:#888;font-size:12px;margin-top:32px">Tidak ingin menerima email ini? <a href="'.$unsub.'">Berhenti berlangganan</a></p><img src="'.url('/o/'.$r->click_code).'" width="1" height="1" alt=""></div>';
        }
        if (in_array($channel->type, ['email', 'microsoft365'], true) && ! $fallback && ($page = $c->site_page_id ? \App\Models\SitePage::find($c->site_page_id) : null)) {
            // Variabel diisi setelah HTML jadi, dan nilainya diamankan dulu supaya nama pelanggan tidak bisa menyisipkan kode.
            $html = \App\Support\PageBlocks::email($page->blocks, $page->theme ?? [], '<br><a href="'.$unsub.'" style="color:#6d7b75">Berhenti berlangganan</a>');
            $payload['html'] = preg_replace_callback('/\{\{\s*([\w.]+)\s*\}\}/', fn ($m) => e(Template::render('{{'.$m[1].'}}', $ctx, $vars)), $html).'<img src="'.url('/o/'.$r->click_code).'" width="1" height="1" alt="">';
            $body = trim($body) !== '' ? $body : $page->name;
        }
        $media = $c->media_path && empty($payload['template']) && ! in_array($channel->type, ['email', 'microsoft365'], true) ? [['type' => \App\Omni\Media::kind(pathinfo($c->media_path, PATHINFO_EXTENSION)), 'path' => $c->media_path, 'name' => basename($c->media_path)]] : [];
        $r->update(['status' => 'sending', 'used_fallback' => $fallback]);
        $m = Outbound::send($conv, ['body' => $body, 'payload' => $payload ?: null, 'attachments' => $media], ['sender_type' => 'bot', 'campaign_id' => $c->id]);
        $r->update(['message_id' => $m->id]);
        self::syncRecipient($m->fresh());
    }

    /** Samakan status penerima dengan status pesannya. */
    public static function syncRecipient(?Message $m): void
    {
        if (! $m?->campaign_id) {
            return;
        }
        $r = CampaignRecipient::where('message_id', $m->id)->with('campaign.fallbackChannel')->first();
        if (! $r || ! in_array($m->status, ['sent', 'delivered', 'read', 'failed'], true)) {
            return;
        }
        if ($m->status === 'failed' && $r->status !== 'failed' && $r->campaign->fallback_channel_id && ! $r->used_fallback) {
            self::deliver($r->campaign, $r->load('contact'), true);

            return;
        }
        $r->update(['status' => $m->status, 'error' => $m->status === 'failed' ? $m->error : null]);
    }

    public static function markReplied(Contact $contact, Message $in): void
    {
        $r = CampaignRecipient::where('contact_id', $contact->id)->whereNull('replied_at')->whereIn('status', ['sent', 'delivered', 'read'])->where('updated_at', '>', now()->subDays(3))
            ->whereHas('message', fn ($q) => $q->where('conversation_id', $in->conversation_id))->latest('id')->first();
        $r?->update(['replied_at' => now()]);
    }

    public static function stats(Campaign $c): array
    {
        $by = $c->recipients()->selectRaw('status, count(*) n')->groupBy('status')->pluck('n', 'status');
        $sent = ($by['sent'] ?? 0) + ($by['delivered'] ?? 0) + ($by['read'] ?? 0);

        return ['total' => $by->sum(), 'pending' => ($by['pending'] ?? 0) + ($by['sending'] ?? 0), 'sent' => $sent, 'delivered' => ($by['delivered'] ?? 0) + ($by['read'] ?? 0), 'read' => $by['read'] ?? 0, 'failed' => $by['failed'] ?? 0, 'skipped' => $by['skipped'] ?? 0,
            'clicked' => $c->recipients()->whereNotNull('clicked_at')->count(), 'replied' => $c->recipients()->whereNotNull('replied_at')->count()];
    }
}
