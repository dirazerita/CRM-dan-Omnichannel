<?php

namespace Tests\Feature;

use App\Models\Channel;
use App\Models\Contact;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\MessageTemplate;
use App\Omni\Outbound;
use App\Support\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** Bentuk webhook dan kiriman keluar tiap kanal, dengan server luar yang dipalsukan. */
class ChannelTest extends TestCase
{
    use RefreshDatabase;

    private function hook(Channel $c, array $body, array $headers = [], bool $form = false)
    {
        $url = '/webhook/'.$c->type.'/'.$c->uuid;
        Tenant::set(null);
        $res = $form ? $this->post($url, $body, $headers) : $this->call('POST', $url, [], [], [], $this->transformHeadersToServerVars($headers + ['Content-Type' => 'application/json', 'Accept' => 'application/json']), json_encode($body));
        Tenant::set($c->workspace_id ? \App\Models\Workspace::find($c->workspace_id) : null);

        return $res;
    }

    private function meta(array $body, string $secret = 'kunci'): array
    {
        return ['X-Hub-Signature-256' => 'sha256='.hash_hmac('sha256', json_encode($body), $secret)];
    }

    private function wa(array $value): array
    {
        return ['object' => 'whatsapp_business_account', 'entry' => [['id' => '1', 'changes' => [['field' => 'messages', 'value' => $value + ['messaging_product' => 'whatsapp', 'metadata' => ['phone_number_id' => '111']]]]]]];
    }

    private function waText(string $id = 'wamid.1', string $text = 'Halo'): array
    {
        return $this->wa(['contacts' => [['profile' => ['name' => 'Sari'], 'wa_id' => '6281234567890']], 'messages' => [['from' => '6281234567890', 'id' => $id, 'timestamp' => (string) time(), 'type' => 'text', 'text' => ['body' => $text]]]]);
    }

    public function test_whatsapp_verifikasi_tanda_tangan_dan_pesan_ganda(): void
    {
        $this->shop();
        $c = $this->channel('whatsapp', ['phone_number_id' => '111', 'access_token' => 't', 'app_secret' => 'kunci']);
        $this->get("/webhook/whatsapp/{$c->uuid}?hub.mode=subscribe&hub.verify_token=rahasia-verifikasi&hub.challenge=9876")->assertOk()->assertSee('9876');
        $this->get("/webhook/whatsapp/{$c->uuid}?hub.mode=subscribe&hub.verify_token=salah&hub.challenge=9876")->assertDontSee('9876');
        $b = $this->waText();
        $this->hook($c, $b, ['X-Hub-Signature-256' => 'sha256=palsu'])->assertForbidden();
        $this->assertSame(0, Message::count());
        $this->hook($c, $b, $this->meta($b))->assertOk();
        $this->hook($c, $b, $this->meta($b))->assertOk();
        $this->assertSame(1, Message::count());
        $k = Contact::firstOrFail();
        $this->assertSame(['Sari', '6281234567890'], [$k->name, $k->phone]);
        $this->assertSame('open', Conversation::first()->status);
    }

    public function test_whatsapp_kirim_teks_tombol_template_dan_status_terbaca(): void
    {
        Http::fake(['graph.facebook.com/*' => Http::sequence()->push(['messages' => [['id' => 'wamid.keluar']]])->push(['messages' => [['id' => 'wamid.tombol']]])->push(['messages' => [['id' => 'wamid.tpl']]])->push(['error' => ['message' => 'Token kedaluwarsa', 'code' => 190]], 401)]);
        $w = $this->shop();
        $c = $this->channel('whatsapp', ['phone_number_id' => '111', 'access_token' => 'token-uji', 'app_secret' => 'kunci']);
        $b = $this->waText();
        $this->hook($c, $b, $this->meta($b));
        $v = Conversation::first();
        $m = Outbound::send($v, ['body' => 'Halo Sari'], ['user_id' => $this->owner($w)->id]);
        $this->assertSame(['sent', 'wamid.keluar'], [$m->fresh()->status, $m->fresh()->external_id]);
        Http::assertSent(fn ($r) => str_ends_with($r->url(), '/111/messages') && $r->hasHeader('Authorization', 'Bearer token-uji') && $r['type'] === 'text' && $r['text']['body'] === 'Halo Sari' && $r['to'] === '6281234567890');

        Outbound::send($v, ['body' => 'Pilih', 'payload' => ['buttons' => [['id' => 'a', 'title' => 'Produk'], ['id' => 'b', 'title' => 'CS']]]]);
        Http::assertSent(fn ($r) => $r['type'] === 'interactive' && $r['interactive']['type'] === 'button' && $r['interactive']['action']['buttons'][1]['reply'] === ['id' => 'b', 'title' => 'CS']);

        Outbound::send($v, ['body' => 'Promo', 'payload' => ['template' => ['name' => 'promo', 'language' => 'id', 'vars' => ['Sari']]]]);
        Http::assertSent(fn ($r) => $r['type'] === 'template' && $r['template']['name'] === 'promo' && $r['template']['components'][0]['parameters'][0]['text'] === 'Sari');

        $s = $this->wa(['statuses' => [['id' => 'wamid.keluar', 'status' => 'read', 'timestamp' => (string) time(), 'recipient_id' => '6281234567890']]]);
        $this->hook($c, $s, $this->meta($s));
        $this->assertSame('read', $m->fresh()->status);

        $x = Outbound::send($v, ['body' => 'Gagal']);
        $this->assertSame('failed', $x->fresh()->status);
        $this->assertSame('error', $c->fresh()->status);
    }

    public function test_whatsapp_di_luar_24_jam_wajib_template(): void
    {
        Http::fake();
        $this->shop();
        $c = $this->channel('whatsapp', ['phone_number_id' => '111', 'access_token' => 't', 'app_secret' => 'kunci']);
        $b = $this->waText();
        $this->hook($c, $b, $this->meta($b));
        Conversation::query()->update(['window_expires_at' => now()->subHour()]);
        $m = Outbound::send(Conversation::first(), ['body' => 'Terlambat']);
        $this->assertSame('failed', $m->fresh()->status);
        $this->assertStringContainsString('24 jam', $m->fresh()->error);
        Http::assertNothingSent();
    }

    public function test_whatsapp_balasan_tombol_dan_iklan_klik_ke_whatsapp(): void
    {
        $this->shop();
        $c = $this->channel('whatsapp', ['phone_number_id' => '111', 'access_token' => 't', 'app_secret' => 'kunci']);
        $b = $this->wa(['contacts' => [['profile' => ['name' => 'Budi'], 'wa_id' => '6281200000009']], 'messages' => [['from' => '6281200000009', 'id' => 'wamid.9', 'timestamp' => (string) time(), 'type' => 'text', 'text' => ['body' => 'Mau tanya promo'], 'referral' => ['source_type' => 'ad', 'source_id' => '777', 'headline' => 'Promo', 'ctwa_clid' => 'klik-1']]]]);
        $this->hook($c, $b, $this->meta($b))->assertOk();
        $this->assertSame('777', \App\Models\ConversionEvent::where('event', 'Lead')->value('ad_id'));
        $b = $this->wa(['contacts' => [['profile' => ['name' => 'Budi'], 'wa_id' => '6281200000009']], 'messages' => [['from' => '6281200000009', 'id' => 'wamid.10', 'timestamp' => (string) time(), 'type' => 'interactive', 'interactive' => ['type' => 'button_reply', 'button_reply' => ['id' => 'opt1', 'title' => 'Harga grosir']]]]]);
        $this->hook($c, $b, $this->meta($b));
        $m = Message::where('external_id', 'wamid.10')->first();
        $this->assertSame(['Harga grosir', 'opt1'], [$m->body, $m->payload['choice']['id']]);
    }

    public function test_ajukan_template_ke_meta(): void
    {
        Http::fake(['graph.facebook.com/*' => Http::response(['id' => '555', 'status' => 'PENDING', 'category' => 'UTILITY'])]);
        $w = $this->shop();
        $c = $this->channel('whatsapp', ['phone_number_id' => '111', 'waba_id' => '222', 'access_token' => 't', 'app_secret' => 'kunci']);
        $t = MessageTemplate::create(['channel_id' => $c->id, 'name' => 'resi', 'body' => 'Halo {{1}}, resi {{2}}', 'examples' => ['Sari', 'JNE1'], 'status' => 'DRAFT']);
        $this->actingAs($this->owner($w))->post("/app/template/{$t->id}/ajukan")->assertSessionHas('ok');
        $this->assertSame(['PENDING', '555'], [$t->fresh()->status, $t->fresh()->external_id]);
        Http::assertSent(fn ($r) => str_contains($r->url(), '/222/message_templates') && $r['components'][0]['example']['body_text'][0] === ['Sari', 'JNE1']);
    }

    public function test_telegram(): void
    {
        Http::fake(['api.telegram.org/*' => Http::response(['ok' => true, 'result' => ['message_id' => 77]])]);
        $this->shop();
        $c = $this->channel('telegram', ['token' => '123:abc']);
        $b = ['update_id' => 1, 'message' => ['message_id' => 5, 'date' => time(), 'text' => 'Halo', 'chat' => ['id' => 42, 'type' => 'private'], 'from' => ['id' => 42, 'first_name' => 'Rina', 'username' => 'rina']]];
        $this->hook($c, $b)->assertForbidden();
        $this->hook($c, $b, ['X-Telegram-Bot-Api-Secret-Token' => 'rahasia-verifikasi'])->assertOk();
        $m = Outbound::send(Conversation::first(), ['body' => 'Hai', 'payload' => ['buttons' => [['id' => 'x', 'title' => 'Ya']]]]);
        $this->assertSame('sent', $m->fresh()->status);
        Http::assertSent(fn ($r) => str_contains($r->url(), 'bot123:abc/sendMessage') && (string) $r['chat_id'] === '42');
    }

    public function test_instagram_komentar_dan_dm(): void
    {
        Http::fake(['*' => Http::response(['message_id' => 'm1', 'recipient_id' => '900', 'id' => 'c2'])]);
        $this->shop();
        $c = $this->channel('instagram', ['ig_id' => '17', 'access_token' => 't', 'app_secret' => 'kunci']);
        $b = ['object' => 'instagram', 'entry' => [['id' => '17', 'time' => time(), 'changes' => [['field' => 'comments', 'value' => ['id' => 'k1', 'text' => 'Harga berapa?', 'from' => ['id' => '900', 'username' => 'budi'], 'media' => ['id' => 'media1']]]]]]];
        $this->hook($c, $b, $this->meta($b))->assertOk();
        $v = Conversation::first();
        $this->assertSame('comment', $v->kind);
        $b = ['object' => 'instagram', 'entry' => [['id' => '17', 'time' => time(), 'messaging' => [['sender' => ['id' => '901'], 'recipient' => ['id' => '17'], 'timestamp' => time() * 1000, 'message' => ['mid' => 'mid1', 'text' => 'Halo DM']]]]]];
        $this->hook($c, $b, $this->meta($b))->assertOk();
        $this->assertSame(2, Conversation::count());
        $m = Outbound::send(Conversation::where('kind', 'dm')->first(), ['body' => 'Halo juga']);
        $this->assertSame('sent', $m->fresh()->status);
    }

    public function test_messenger(): void
    {
        Http::fake(['graph.facebook.com/*' => Http::response(['message_id' => 'm.keluar', 'recipient_id' => '5', 'first_name' => 'Tono', 'last_name' => 'S'])]);
        $this->shop();
        $c = $this->channel('messenger', ['page_id' => '10', 'access_token' => 't', 'app_secret' => 'kunci']);
        $b = ['object' => 'page', 'entry' => [['id' => '10', 'time' => time(), 'messaging' => [['sender' => ['id' => '5'], 'recipient' => ['id' => '10'], 'timestamp' => time() * 1000, 'message' => ['mid' => 'm.1', 'text' => 'Halo page']]]]]];
        $this->hook($c, $b, $this->meta($b))->assertOk();
        $m = Outbound::send(Conversation::first(), ['body' => 'Halo']);
        $this->assertSame('sent', $m->fresh()->status);
    }

    public function test_line(): void
    {
        Http::fake(['api.line.me/*' => Http::response(['sentMessages' => [['id' => 'L1']], 'displayName' => 'Yuki'])]);
        $this->shop();
        $c = $this->channel('line', ['access_token' => 't', 'channel_secret' => 'rahasia']);
        $b = ['destination' => 'U0', 'events' => [['type' => 'message', 'mode' => 'active', 'timestamp' => time() * 1000, 'source' => ['type' => 'user', 'userId' => 'U1'], 'replyToken' => 'rt', 'webhookEventId' => 'e1', 'message' => ['id' => 'm1', 'type' => 'text', 'text' => 'Halo LINE']]]];
        $this->hook($c, $b, ['x-line-signature' => 'salah'])->assertForbidden();
        $this->hook($c, $b, ['x-line-signature' => base64_encode(hash_hmac('sha256', json_encode($b), 'rahasia', true))])->assertOk();
        $this->assertSame('sent', Outbound::send(Conversation::first(), ['body' => 'Hai'])->fresh()->status);
    }

    public function test_gateway_tidak_resmi_dan_sms(): void
    {
        Http::fake(['api.fonnte.com/*' => Http::response(['status' => true, 'id' => ['F1']]), '*wablas.com/*' => Http::response(['status' => true, 'data' => ['messages' => [['id' => 'W1', 'status' => 'pending']]]]), 'api.twilio.com/*' => Http::response(['sid' => 'SM1', 'status' => 'queued'], 201)]);
        $this->shop();
        $f = $this->channel('fonnte', ['token' => 'tk']);
        $this->hook($f, ['device' => '6281', 'sender' => '6281300000001', 'message' => 'Halo Fonnte', 'name' => 'Ani', 'inboxid' => '99', 'timestamp' => time()], [], true)->assertOk();
        $this->assertSame('sent', Outbound::send(Conversation::latest('id')->first(), ['body' => 'Hai'])->fresh()->status);
        $w = $this->channel('wablas', ['base_url' => 'https://pati.wablas.com', 'token' => 'tk', 'secret_key' => 'sk']);
        $this->hook($w, ['id' => 'w9', 'phone' => '6281300000002', 'message' => 'Halo Wablas', 'pushName' => 'Dedi', 'isGroup' => false, 'isFromMe' => false])->assertOk();
        $this->assertSame('sent', Outbound::send(Conversation::latest('id')->first(), ['body' => 'Hai'])->fresh()->status);
        $t = $this->channel('twilio', ['account_sid' => 'AC1', 'auth_token' => 'at', 'from' => '+15005550006']);
        $b = ['MessageSid' => 'SMin', 'From' => '+6281300000003', 'To' => '+15005550006', 'Body' => 'Halo SMS'];
        $this->hook($t, $b, ['X-Twilio-Signature' => 'salah'], true)->assertForbidden();
        $this->hook($t, $b, ['X-Twilio-Signature' => \App\Omni\Drivers\Twilio::signature($t->webhookUrl(), $b, 'at')], true)->assertOk();
        $this->assertSame('sent', Outbound::send(Conversation::latest('id')->first(), ['body' => 'Hai'])->fresh()->status);
        $this->assertSame(3, Conversation::count());
    }

    public function test_marketplace_dan_tiktok_menolak_tanda_tangan_palsu(): void
    {
        $this->shop();
        foreach ([['shopee', ['partner_key' => 'k', 'partner_id' => '1', 'shop_id' => '2']], ['tiktok_shop', ['app_key' => 'a', 'app_secret' => 'k']], ['lazada', ['app_key' => 'a', 'app_secret' => 'k']], ['tiktok', ['app_secret' => 'k']], ['viber', ['token' => 'k']], ['custom', ['secret' => 'k']]] as [$t, $cred]) {
            $this->hook($this->channel($t, $cred), ['a' => 1], ['Authorization' => 'palsu'])->assertForbidden();
        }
    }

    public function test_kanal_kustom_dua_arah(): void
    {
        Http::fake(['penerima.test/*' => Http::response(['id' => 'ok1'])]);
        $this->shop();
        $c = $this->channel('custom', ['outbound_url' => 'https://penerima.test/x', 'secret' => 'k']);
        $b = ['user_id' => 'u1', 'name' => 'Pengguna', 'text' => 'Halo dari aplikasi', 'id' => 'p1'];
        $this->hook($c, $b, ['X-Signature' => hash_hmac('sha256', json_encode($b), 'k')])->assertOk();
        $this->assertSame('Halo dari aplikasi', Message::value('body'));
    }

    public function test_kanal_demo_tidak_pernah_menghubungi_luar(): void
    {
        Http::fake();
        $this->shop();
        $c = $this->channel('whatsapp', [], ['is_demo' => true, 'status' => 'demo']);
        \App\Omni\Inbound::process($c, [new \App\Omni\InboundMessage(userId: '6281234567890', externalId: 'd1', text: 'Halo', name: 'Demo', phone: '6281234567890')]);
        $m = Outbound::send(Conversation::first(), ['body' => 'Hai']);
        $this->assertTrue($m->fresh()->is_simulated);
        $this->assertSame('delivered', $m->fresh()->status);
        Http::assertNothingSent();
        $this->hook($c, ['x' => 1])->assertNotFound();
    }
}
