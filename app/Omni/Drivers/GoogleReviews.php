<?php

namespace App\Omni\Drivers;

use App\Models\Conversation;
use App\Models\Message;
use App\Omni\ChannelException;
use App\Omni\InboundMessage;
use Carbon\Carbon;

/** Ulasan Google Business Profile. Setiap ulasan menjadi satu percakapan, balasannya tampil publik di Google. */
class GoogleReviews extends Driver
{
    use UsesOAuth;

    private const API = 'https://businessprofilereviews.googleapis.com/v1alpha';

    public const STARS = ['ONE' => 1, 'TWO' => 2, 'THREE' => 3, 'FOUR' => 4, 'FIVE' => 5];

    protected function oauth(): array
    {
        return ['auth' => 'https://accounts.google.com/o/oauth2/v2/auth', 'token' => 'https://oauth2.googleapis.com/token', 'scopes' => 'https://www.googleapis.com/auth/business.manage', 'extra' => ['access_type' => 'offline', 'prompt' => 'consent']];
    }

    private function place(): string
    {
        $id = preg_replace('#^.*locations/#', '', (string) $this->channel->cred('location_id'));
        if ($id !== '') {
            return 'locations/'.$id;
        }
        if ($auto = $this->channel->state['location'] ?? null) {
            return $auto;
        }
        // Belum dipilih: pakai lokasi pertama di akun yang dihubungkan.
        $acc = $this->http()->get('https://mybusinessaccountmanagement.googleapis.com/v1/accounts');
        foreach ($acc->json('accounts') ?? [] as $a) {
            $l = $this->http()->get('https://mybusinessbusinessinformation.googleapis.com/v1/'.$a['name'].'/locations', ['readMask' => 'name,title', 'pageSize' => 1])->json('locations.0');
            if ($l) {
                $this->channel->putState(['location' => $l['name'], 'location_name' => $l['title'] ?? null]);

                return $l['name'];
            }
        }
        throw new ChannelException('Tidak ada lokasi bisnis di akun Google ini: '.($acc->json('error.message') ?? 'periksa izin aksesnya'));
    }

    public function test(): string
    {
        $r = $this->http()->get(self::API.'/'.$this->place().'/reviewSummary');
        if ($r->failed()) {
            $this->fail($r, 'Google');
        }

        return 'Terhubung, rata-rata '.round((float) $r->json('averageRating'), 1).' dari '.(int) $r->json('reviewCount').' ulasan';
    }

    public function poll(): iterable
    {
        // Ulasan jarang masuk, jadi cukup dicek tiap 15 menit.
        $state = $this->channel->state ?? [];
        if (isset($state['checked']) && now()->subMinutes(15)->lt($state['checked'])) {
            return;
        }
        $r = $this->http()->get(self::API.'/'.$this->place().'/reviews', ['pageSize' => 50, 'orderBy' => 'updateTime desc']);
        if ($r->failed()) {
            $this->fail($r, 'Google');
        }
        $since = $state['last'] ?? null;
        $newest = $since;
        foreach (array_reverse($r->json('reviews') ?? []) as $x) {
            $at = (string) ($x['updateTime'] ?? $x['createTime'] ?? '');
            if ($since && $at <= $since) {
                continue;
            }
            $newest = max((string) $newest, $at);
            // Saat pertama disambungkan, ulasan lama yang sudah dibalas tidak perlu masuk.
            if (! empty($x['reviewReply']['comment'])) {
                continue;
            }
            yield $this->toInbound($x, $at);
        }
        $this->channel->putState(['last' => $newest, 'checked' => now()->toIso8601String()]);
    }

    private function toInbound(array $x, string $at): InboundMessage
    {
        $stars = self::STARS[$x['starRating'] ?? ''] ?? (int) ($x['starRating'] ?? 0);
        $who = $x['reviewer']['displayName'] ?? 'Pengguna Google';

        return new InboundMessage(userId: (string) $x['name'], externalId: $x['name'].'@'.$at, text: str_repeat('★', $stars).str_repeat('☆', max(0, 5 - $stars)).(filled($x['comment'] ?? null) ? "\n".$x['comment'] : "\n(tanpa komentar)"), payload: ['stars' => $stars],
            name: $who, at: $at ? Carbon::parse($at) : null, kind: 'review', threadId: (string) $x['name'], subject: 'Ulasan Google '.$stars.' bintang');
    }

    public function send(Message $m, Conversation $c): ?string
    {
        if ($m->attachments) {
            throw new ChannelException('Balasan ulasan Google hanya berupa teks.');
        }
        $r = $this->http()->patch(self::API.'/'.$c->external_id.'/reply', ['comment' => mb_substr((string) $m->body, 0, 4096)]);
        if ($r->failed()) {
            $this->fail($r, 'Google');
        }

        return null;
    }
}
