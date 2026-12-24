<?php

namespace Tests\Feature;

use App\Models\Channel;
use App\Models\Contact;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\Workspace;
use App\Omni\Inbound;
use App\Omni\Outbound;
use App\Support\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** X, WeChat, ulasan Google, dan Microsoft 365 dengan server tiruan. */
class NewChannelTest extends TestCase
{
    use RefreshDatabase;

    private function kanal(string $type, array $cred, array $state = []): Channel
    {
        Tenant::set(Workspace::first() ?? $this->demo());

        return Channel::create(['name' => $type, 'type' => $type, 'is_demo' => false, 'status' => 'connected', 'credentials' => $cred, 'state' => $state])->fresh();
    }

    private const OAUTH = ['client_id' => 'cid', 'client_secret' => 'csec'];

    public function test_menghubungkan_akun_lewat_oauth_lalu_token_diperbarui_sendiri(): void
    {
        $this->demo();
        $c = $this->kanal('microsoft365', self::OAUTH);
        $this->as('owner');
        $to = $this->post('/app/kanal/'.$c->id.'/hubungkan')->assertRedirect()->headers->get('Location');
        parse_str(parse_url($to, PHP_URL_QUERY), $q);
        $this->assertStringStartsWith('https://login.microsoftonline.com/common/oauth2/v2.0/authorize', $to);
        $this->assertSame(['cid', url('/app/kanal/oauth/balik'), 'S256'], [$q['client_id'], $q['redirect_uri'], $q['code_challenge_method']]);
        $this->get('/app/kanal/oauth/balik?code=x&state=salah')->assertSessionHas('gagal');
        $to = $this->post('/app/kanal/'.$c->id.'/hubungkan')->headers->get('Location');
        parse_str(parse_url($to, PHP_URL_QUERY), $q);
        Http::fake(['login.microsoftonline.com/*' => Http::sequence()->push(['access_token' => 'A1', 'refresh_token' => 'R1', 'expires_in' => 3600])->push(['access_token' => 'A2', 'expires_in' => 3600]), 'graph.microsoft.com/v1.0/me?*' => Http::response(['mail' => 'Tim@Toko.co.id'])]);
        $this->get('/app/kanal/oauth/balik?code=kode&state='.$q['state'])->assertSessionHas('ok', 'Terhubung ke tim@toko.co.id');
        Http::assertSent(fn ($r) => str_contains($r->url(), '/token') && $r['code'] === 'kode' && rtrim(strtr(base64_encode(hash('sha256', $r['code_verifier'], true)), '+/', '-_'), '=') === $q['code_challenge']);
        Tenant::set(Workspace::first());
        $c = $c->fresh();
        $this->assertSame(['A1', 'R1', 'connected'], [$c->cred('access_token'), $c->cred('refresh_token'), $c->status]);
        $this->travel(59)->minutes();
        $c->driver()->test();
        // Penyedia yang tidak mengirim refresh token baru tetap memakai yang lama.
        $this->assertSame(['A2', 'R1'], [$c->fresh()->cred('access_token'), $c->fresh()->cred('refresh_token')]);
    }

    public function test_email_microsoft_masuk_lewat_delta_dan_dibalas_di_utas_yang_sama(): void
    {
        $c = $this->kanal('microsoft365', self::OAUTH + ['access_token' => 'A', 'refresh_token' => 'R'], ['token_until' => now()->addHour()->toIso8601String(), 'address' => 'tim@toko.co.id']);
        $mail = fn ($id, $from, $h = []) => ['id' => $id, 'internetMessageId' => "<{$id}@x>", 'subject' => 'Tanya stok', 'from' => ['emailAddress' => ['name' => 'Lia', 'address' => $from]], 'receivedDateTime' => now()->toIso8601String(), 'uniqueBody' => ['content' => 'Masih ada?'], 'hasAttachments' => $id === 'm1', 'internetMessageHeaders' => $h];
        Http::fake([
            '*messages/delta*' => Http::response(['value' => [$mail('m1', 'lia@contoh.com'), $mail('m2', 'tim@toko.co.id'), $mail('m3', 'robot@contoh.com', [['name' => 'Auto-Submitted', 'value' => 'auto-replied']]), ['id' => 'm4', '@removed' => ['reason' => 'deleted']]], '@odata.deltaLink' => 'https://graph.microsoft.com/v1.0/me/mailFolders/inbox/messages/delta?$deltatoken=T']),
            '*/messages/m1/attachments' => Http::response(['value' => [['name' => 'a.pdf', 'contentType' => 'application/pdf', 'contentBytes' => base64_encode('%PDF-1.4 isi')]]]),
            '*/messages/m1/createReply' => function () use (&$n) {
                return Http::response(['id' => 'd1', 'internetMessageId' => '<balasan'.(++$n).'@x>', 'body' => ['content' => '<html><body>kutipan</body></html>']]);
            },
            '*/messages/d1*' => Http::response([]),
        ]);
        $this->assertSame(1, Inbound::process($c, $c->driver()->poll()));
        $conv = Conversation::latest('id')->first();
        $this->assertSame(['email', 'Tanya stok', 'lia@contoh.com'], [$conv->kind, $conv->subject, $conv->contact->email]);
        $this->assertSame('a.pdf', $conv->messages()->first()->attachments[0]['name']);
        $this->assertStringContainsString('deltatoken=T', $c->fresh()->state['delta']);
        $m = Outbound::send($conv->fresh(), ['body' => 'Masih ada kak'])->fresh();
        $this->assertSame(['sent', "balasan{$n}@x"], [$m->status, $m->external_id]);
        Http::assertSent(fn ($r) => $r->method() === 'PATCH' && str_starts_with($r['body']['content'], 'Masih ada kak') && str_contains($r['body']['content'], 'kutipan'));
        Http::assertSent(fn ($r) => str_ends_with($r->url(), '/messages/d1/send'));
    }

    public function test_dm_x_memeriksa_tanda_tangan_dan_membalas(): void
    {
        $c = $this->kanal('x', self::OAUTH + ['bearer' => 'B', 'access_token' => 'A', 'refresh_token' => 'R'], ['token_until' => now()->addHour()->toIso8601String(), 'user_id' => '1']);
        $url = '/webhook/x/'.$c->uuid;
        $this->get($url.'?crc_token=abc')->assertOk()->assertExactJson(['response_token' => 'sha256='.base64_encode(hash_hmac('sha256', 'abc', 'csec', true))]);
        $body = json_encode(['data' => ['event_type' => 'dm.received', 'payload' => ['direct_message_events' => [['type' => 'message_create', 'id' => 'e1', 'created_timestamp' => (string) (time() * 1000), 'message_create' => ['sender_id' => '99', 'target' => ['recipient_id' => '1'], 'message_data' => ['text' => 'Halo dari X']]]], 'users' => ['99' => ['data' => ['name' => 'Beni', 'username' => 'beni']]]]]]);
        $post = fn ($sig) => $this->call('POST', $url, [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_X_TWITTER_WEBHOOKS_SIGNATURE_OAUTH2' => $sig], $body);
        $post('sha256=palsu')->assertForbidden();
        $post('sha256='.base64_encode(hash_hmac('sha256', $body, 'csec', true)))->assertOk();
        Tenant::set(Workspace::first());
        $conv = Conversation::latest('id')->first();
        $this->assertSame(['Beni', 'Halo dari X'], [$conv->contact->name, $conv->messages()->first()->body]);
        Http::fake(['api.x.com/2/dm_conversations/with/99/messages' => Http::response(['data' => ['dm_event_id' => 'e2']])]);
        $this->assertSame('e2', Outbound::send($conv->fresh(), ['body' => 'Hai'])->fresh()->external_id);
    }

    public function test_wechat_membaca_xml_dan_menolak_tanda_tangan_lama(): void
    {
        $c = $this->kanal('wechat', ['app_id' => 'a', 'app_secret' => 'b', 'token' => 'rahasia']);
        $q = function (int $t) {
            $a = ['rahasia', (string) $t, 'n1'];
            sort($a, SORT_STRING);

            return '?timestamp='.$t.'&nonce=n1&signature='.sha1(implode('', $a));
        };
        $url = '/webhook/wechat/'.$c->uuid;
        $this->assertSame('gema', $this->get($url.$q(time()).'&echostr=gema')->assertOk()->getContent());
        $xml = '<xml><ToUserName><![CDATA[gh_1]]></ToUserName><FromUserName><![CDATA[oUser1]]></FromUserName><CreateTime>'.time().'</CreateTime><MsgType><![CDATA[text]]></MsgType><Content><![CDATA[Halo & selamat]]></Content><MsgId>555</MsgId></xml>';
        $post = fn ($s) => $this->call('POST', $url.$s, [], [], [], ['CONTENT_TYPE' => 'text/xml'], $xml);
        $post($q(time() - 3600))->assertForbidden();
        $this->assertSame('success', $post($q(time()))->assertOk()->getContent());
        Tenant::set(Workspace::first());
        $m = Message::where('external_id', '555')->sole();
        $this->assertSame('Halo & selamat', $m->body);
        Http::fake(['*/cgi-bin/token*' => Http::sequence()->push(['access_token' => 'basi'])->push(['access_token' => 'baru']), '*/message/custom/send*' => Http::sequence()->push(['errcode' => 40001, 'errmsg' => 'invalid'])->push(['errcode' => 0])]);
        $this->assertSame('sent', Outbound::send($m->conversation->fresh(), ['body' => 'Siap'])->fresh()->status);
        Http::assertSent(fn ($r) => str_contains($r->url(), 'access_token=baru') && $r['touser'] === 'oUser1' && $r['text']['content'] === 'Siap');
    }

    public function test_ulasan_google_menjadi_percakapan_dan_balasannya_ke_ulasan_itu(): void
    {
        $c = $this->kanal('google_review', self::OAUTH + ['access_token' => 'A', 'refresh_token' => 'R', 'location_id' => '7'], ['token_until' => now()->addHour()->toIso8601String()]);
        Http::fake(['*/locations/7/reviews?*' => Http::response(['reviews' => [
            ['name' => 'locations/7/reviews/r2', 'starRating' => 'TWO', 'comment' => 'Lama sekali', 'reviewer' => ['displayName' => 'Doni'], 'createTime' => '2026-12-20T01:00:00Z', 'updateTime' => '2026-12-20T01:00:00Z'],
            ['name' => 'locations/7/reviews/r1', 'starRating' => 'FIVE', 'comment' => 'Mantap', 'reviewer' => ['displayName' => 'Eka'], 'updateTime' => '2026-12-19T01:00:00Z', 'reviewReply' => ['comment' => 'Terima kasih']]]]),
            '*/reviews/r2/reply' => Http::response(['comment' => 'Maaf'])]);
        $bots = Message::where('sender_type', 'bot')->count();
        $this->assertSame(1, Inbound::process($c, $c->driver()->poll()));
        $conv = Conversation::where('kind', 'review')->latest('id')->first();
        $this->assertSame(['Doni', 'Ulasan Google 2 bintang', "★★☆☆☆\nLama sekali"], [$conv->contact->name, $conv->subject, $conv->messages()->first()->body]);
        $this->assertSame($bots, Message::where('sender_type', 'bot')->count());
        // Dalam 15 menit tidak bertanya lagi ke Google.
        $this->assertSame(0, Inbound::process($c->fresh(), $c->fresh()->driver()->poll()));
        $this->assertSame('sent', Outbound::send($conv->fresh(), ['body' => 'Maaf atas keterlambatannya'])->fresh()->status);
        Http::assertSent(fn ($r) => $r->method() === 'PATCH' && str_ends_with($r->url(), '/locations/7/reviews/r2/reply'));
        $this->assertSame(0, Contact::where('name', 'Eka')->count());
    }
}
