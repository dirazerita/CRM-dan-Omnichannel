<?php

namespace Tests\Feature;

use App\Integrations\Receiver;
use App\Integrations\Sender;
use App\Models\AppInstall;
use App\Models\Contact;
use App\Models\Order;
use App\Support\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** Lead dan pesanan dari aplikasi lain, serta sambungan yang memakai tanda tangan sendiri. */
class IncomingAppTest extends TestCase
{
    use RefreshDatabase;

    private \App\Models\Workspace $w;

    protected function setUp(): void
    {
        parent::setUp();
        $this->w = $this->shop();
        Http::preventStrayRequests();
    }

    private function app2(string $app, array $sec = ['secret' => 'kunci'], array $set = []): AppInstall
    {
        Tenant::set($this->w);

        return AppInstall::create(['app' => $app, 'settings' => $set, 'secrets' => $sec, 'events' => [], 'is_active' => true])->fresh();
    }

    private function hook(AppInstall $a, array $d, callable $sign): \Illuminate\Testing\TestResponse
    {
        $raw = json_encode($d);
        $h = [];
        foreach ($sign($raw) as $k => $v) {
            $h['HTTP_'.strtoupper(str_replace('-', '_', $k))] = $v;
        }
        $r = $this->call('POST', Receiver::url($a), [], [], [], $h + ['CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json'], $raw);
        Tenant::set($this->w);

        return $r;
    }

    public function test_formulir_diperiksa_tanda_tangannya_dan_tidak_dobel(): void
    {
        $a = $this->app2('typeform');
        $d = ['form_response' => ['token' => 'abc', 'definition' => ['title' => 'Minta penawaran', 'fields' => [['id' => '1', 'title' => 'Siapa nama Anda?'], ['id' => '2', 'title' => 'Surel'], ['id' => '3', 'title' => 'Butuh apa?']]], 'answers' => [['type' => 'text', 'text' => 'Rina', 'field' => ['id' => '1']], ['type' => 'email', 'email' => 'rina@contoh.com', 'field' => ['id' => '2']], ['type' => 'choices', 'choices' => ['labels' => ['Kopi', 'Mesin']], 'field' => ['id' => '3']]]]];
        $ok = fn ($raw) => ['Typeform-Signature' => 'sha256='.base64_encode(hash_hmac('sha256', $raw, 'kunci', true))];
        $this->hook($a, $d, fn () => ['Typeform-Signature' => 'sha256=palsu'])->assertForbidden();
        $this->assertSame(0, Contact::count());
        $this->hook($a, $d, $ok)->assertOk();
        $this->hook($a, $d, $ok)->assertOk();
        $c = Contact::sole();
        $this->assertSame(['Rina', 'rina@contoh.com'], [$c->name, $c->email]);
        $this->assertSame(1, $c->timeline()->where('type', 'form')->count());
        $this->assertStringContainsString('Butuh apa?: Kopi, Mesin', $c->timeline()->where('type', 'form')->value('body'));
        $this->assertSame(1, $a->fresh()->runs);
        // Alamat yang diubah, aplikasi yang dimatikan, dan aplikasi pengirim tidak menerima apa pun.
        $this->postJson(Receiver::url($a).'x', $d)->assertNotFound();
        $a->update(['is_active' => false]);
        $this->hook($a, $d, $ok)->assertNotFound();
        $this->postJson(str_replace('typeform', 'jotform', Receiver::url($a)), $d)->assertNotFound();
    }

    public function test_tally_jotform_google_dan_calendly(): void
    {
        $b64 = fn ($h) => fn ($raw) => [$h => base64_encode(hash_hmac('sha256', $raw, 'kunci', true))];
        $this->hook($this->app2('tally'), ['eventType' => 'FORM_RESPONSE', 'data' => ['responseId' => 'r1', 'formName' => 'Daftar', 'fields' => [['label' => 'Nama', 'type' => 'INPUT_TEXT', 'value' => 'Budi'], ['label' => 'HP', 'type' => 'INPUT_PHONE_NUMBER', 'value' => '+6281200000001'], ['label' => 'Paket', 'type' => 'MULTIPLE_CHOICE', 'value' => ['x2'], 'options' => [['id' => 'x1', 'text' => 'Hemat'], ['id' => 'x2', 'text' => 'Lengkap']]]]]], $b64('Tally-Signature'))->assertOk();
        $this->assertStringContainsString('Paket: Lengkap', Contact::where('phone', '6281200000001')->sole()->timeline()->value('body'));
        $j = $this->app2('jotform', []);
        $this->post(Receiver::url($j), ['submissionID' => '9', 'formTitle' => 'Keluhan', 'rawRequest' => json_encode(['slug' => 'x', 'q3_namaLengkap' => ['first' => 'Siti', 'last' => 'Aminah'], 'q4_nomorTelepon' => ['full' => '0812-0000-0002'], 'q5_pesan' => 'Halo'])])->assertOk();
        Tenant::set($this->w);
        $this->assertSame('Siti Aminah', Contact::where('phone', '6281200000002')->sole()->name);
        $g = $this->app2('google_forms', []);
        $this->postJson(Receiver::url($g), ['id' => 'g1', 'form' => 'Survei', 'answers' => ['Nama' => 'Dewi', 'Nomor WhatsApp' => '081200000003', 'Minat' => ['A', 'B']]])->assertOk();
        Tenant::set($this->w);
        $this->assertSame('Dewi', Contact::where('phone', '6281200000003')->sole()->name);
        $k = $this->app2('calendly');
        $d = ['event' => 'invitee.created', 'payload' => ['uri' => 'https://api.calendly.com/i/1', 'name' => 'Eko', 'email' => 'eko@contoh.com', 'scheduled_event' => ['name' => 'Demo 30 menit', 'start_time' => '2027-01-05T03:00:00Z'], 'questions_and_answers' => [['question' => 'Topik', 'answer' => 'Harga']]]];
        $sig = fn (int $t) => fn ($raw) => ['Calendly-Webhook-Signature' => 't='.$t.',v1='.hash_hmac('sha256', $t.'.'.$raw, 'kunci')];
        $this->hook($k, $d, $sig(time() - 900))->assertForbidden();
        $this->hook($k, $d, $sig(time()))->assertOk();
        $this->assertStringContainsString('10:00', Contact::where('email', 'eko@contoh.com')->sole()->timeline()->value('body'));
    }

    public function test_iklan_formulir_meta_diambil_lewat_graph(): void
    {
        $a = $this->app2('meta_leads', ['secret' => 'kunci', 'token' => 'EAAG']);
        $u = Receiver::url($a);
        $this->get($u.'?hub_mode=subscribe&hub_verify_token=salah&hub_challenge=77')->assertNotFound();
        $this->get($u.'?hub_mode=subscribe&hub_verify_token='.Receiver::verifyToken($a).'&hub_challenge=77')->assertOk()->assertSeeText('77');
        Http::fake(['graph.facebook.com/*/444*' => Http::response(['ad_id' => '12', 'campaign_name' => 'Promo Januari', 'form_id' => '3', 'field_data' => [['name' => 'full_name', 'values' => ['Fajar']], ['name' => 'phone_number', 'values' => ['+6281200000004']], ['name' => 'kota_anda', 'values' => ['Solo']]]])]);
        $d = ['object' => 'page', 'entry' => [['id' => '1', 'changes' => [['field' => 'leadgen', 'value' => ['leadgen_id' => '444', 'form_id' => '3']]]]]];
        $sign = fn ($raw) => ['X-Hub-Signature-256' => 'sha256='.hash_hmac('sha256', $raw, 'kunci')];
        $this->hook($a, $d, $sign)->assertOk();
        $c = Contact::where('phone', '6281200000004')->sole();
        $this->assertSame(['Fajar', '12'], [$c->name, $c->referral['ad_id']]);
        $this->assertStringContainsString('Promo Januari', $c->timeline()->value('title'));
        Http::assertSent(fn ($r) => $r->hasHeader('Authorization', 'Bearer EAAG'));
        // Aplikasi Meta yang sama dengan kanal Messenger: lead ikut diterima lewat webhook kanal.
        $ch = \App\Models\Channel::create(['type' => 'messenger', 'name' => 'Halaman', 'is_active' => true, 'is_demo' => false, 'credentials' => ['page_id' => '1', 'access_token' => 'PAGE', 'app_secret' => 'as']]);
        Http::fake(['graph.facebook.com/*/555*' => Http::response(['field_data' => [['name' => 'email', 'values' => ['gita@contoh.com']]]])]);
        $raw = json_encode(['object' => 'page', 'entry' => [['id' => '1', 'changes' => [['field' => 'leadgen', 'value' => ['leadgen_id' => '555']]]]]]);
        $this->call('POST', '/webhook/messenger/'.$ch->uuid, [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_X_HUB_SIGNATURE_256' => 'sha256='.hash_hmac('sha256', $raw, 'as')], $raw)->assertOk();
        Tenant::set($this->w);
        $this->assertTrue(Contact::where('email', 'gita@contoh.com')->exists());
    }

    public function test_pesanan_scalev_lynk_dan_mayar(): void
    {
        $s = $this->app2('scalev');
        $o = ['id' => 'u-1', 'order_id' => '250130J', 'status' => 'pending', 'payment_status' => 'unpaid', 'gross_revenue' => '168724.00', 'shipping_cost' => '19000.00', 'shipping_discount' => '0.00', 'destination_address' => ['name' => 'Hana', 'phone' => '6281200000005', 'address' => 'Jl. A', 'city' => 'Kota Surabaya'], 'orderlines' => [['product_name' => 'Madu', 'variant_sku' => 'M1', 'quantity' => 1, 'product_price' => '150000.00']]];
        $sign = fn ($raw) => ['X-Scalev-Hmac-Sha256' => base64_encode(hash_hmac('sha256', $raw, 'kunci', true))];
        $this->hook($s, ['event' => 'order.spam_created', 'data' => ['is_probably_spam' => true] + $o], $sign)->assertOk();
        $this->assertSame(0, Order::count());
        $this->hook($s, ['event' => 'order.created', 'data' => $o], $sign)->assertOk();
        $x = Order::sole();
        $this->assertSame([168724.0, 'unpaid', 'scalev', 'Hana'], [$x->total, $x->payment_status, $x->source, $x->contact->name]);
        $this->hook($s, ['event' => 'order.status_changed', 'data' => ['status' => 'shipped', 'payment_status' => 'paid', 'shipment_receipt' => 'NV1', 'courier_service' => ['courier' => ['name' => 'Ninja Xpress']]] + $o], $sign)->assertOk();
        $this->assertSame(['paid', 'shipped', 'NV1'], [($x = Order::sole())->payment_status, $x->status, $x->awb]);

        $l = $this->app2('lynkid');
        $d = ['event' => 'payment.received', 'data' => ['message_id' => 'm1', 'message_action' => 'SUCCESS', 'message_data' => ['refId' => 'LY1', 'customer' => ['name' => 'Indra', 'phone' => '081200000006'], 'totals' => ['grandTotal' => 99000], 'items' => [['title' => 'Ebook', 'price' => 99000, 'qty' => 1]]]]];
        $this->hook($l, $d, fn () => ['X-Lynk-Signature' => hash('sha256', '1LY1m1kunci')])->assertForbidden();
        $this->hook($l, $d, fn () => ['X-Lynk-Signature' => hash('sha256', '99000LY1m1kunci')])->assertOk();
        $this->assertSame([99000.0, 'paid'], [($y = Order::where('source', 'lynkid')->sole())->total, $y->payment_status]);

        $m = $this->app2('mayar', []);
        $p = ['event' => 'payment.received', 'data' => ['id' => 'pay-1', 'status' => 'SUCCESS', 'amount' => 50000, 'customerName' => 'Joko', 'customerMobile' => '081200000007', 'productName' => 'Webinar']];
        $this->postJson(Receiver::url($m), ['event' => 'payment.reminder'] + $p)->assertOk();
        $this->postJson(Receiver::url($m), $p)->assertOk();
        $this->postJson(Receiver::url($m), $p)->assertOk();
        Tenant::set($this->w);
        $this->assertSame(50000.0, Order::where('source', 'mayar')->sole()->total);
    }

    public function test_akuntansi_memakai_tanda_tangan_dan_membaca_penolakan(): void
    {
        $p = ['event' => 'order.paid', 'contact' => ['name' => 'Kiki', 'email' => 'k@contoh.com', 'phone' => '6281200000008'], 'order' => ['id' => 1, 'number' => 'INV-1', 'total' => 120000, 'contact_id' => 1, 'items' => [['name' => 'Kopi', 'qty' => 2, 'price' => 60000]]]];
        $a = $this->app2('accurate', ['token' => 'aat', 'secret' => 'kunci'], ['customer' => 'C.1', 'item' => 'JASA']);
        Http::fake(['account.accurate.id/api/api-token.do' => Http::response(['s' => true, 'd' => ['database' => ['host' => 'https://zeus.accurate.id']]]), 'zeus.accurate.id/*' => Http::sequence()->push(['s' => true, 'd' => ['ok']])->push(['s' => false, 'd' => ['Barang tidak ditemukan']])]);
        $this->assertTrue(Sender::deliver($a, $p));
        Http::assertSent(fn ($r) => str_contains($r->url(), 'sales-invoice/save.do') && $r['detailItem[0].unitPrice'] == 120000 && $r->header('X-Api-Signature')[0] === base64_encode(hash_hmac('sha256', $r->header('X-Api-Timestamp')[0], 'kunci', true)));
        $this->assertFalse(Sender::deliver($a, $p));
        $this->assertStringContainsString('Barang tidak ditemukan', $a->fresh()->last_error);
        $j = $this->app2('jurnal', ['secret' => 'kunci'], ['client' => 'cid', 'customer' => 'Umum', 'item' => 'Penjualan']);
        Http::fake(['api.mekari.com/*' => Http::response(['sales_invoice' => ['id' => 1]], 201)]);
        $this->assertTrue(Sender::deliver($j, $p));
        Http::assertSent(fn ($r) => str_contains($r->url(), 'api.mekari.com') && str_contains($r->header('Authorization')[0], base64_encode(hash_hmac('sha256', 'date: '.$r->header('Date')[0]."\nPOST /public/jurnal/api/v1/sales_invoices HTTP/1.1", 'kunci', true))) && $r['sales_invoice']['transaction_lines_attributes'][0]['rate'] == 120000);
        // Alamat server lain tidak pernah menerima kunci.
        $z = $this->app2('zendesk', ['token' => 'token-zendesk'], ['shop' => 'jahat.contoh.com', 'email' => 'a@b.co']);
        $this->assertFalse(Sender::deliver($z, $p));
        $t = $this->app2('tiktok_events', ['token' => 'token-tiktok'], ['list' => 'PX']);
        Http::fake(['business-api.tiktok.com/*' => Http::response(['code' => 40001, 'message' => 'Access token salah'])]);
        $this->assertFalse(Sender::deliver($t, $p));
        $this->assertStringContainsString('Access token salah', $t->fresh()->last_error);
        Http::assertSent(fn ($r) => str_contains($r->url(), 'tiktok') && str_contains($r->body(), hash('sha256', 'k@contoh.com')) && ! str_contains($r->body(), 'k@contoh.com'));
    }

    public function test_chat_blibli_memakai_token_sekali_pakai(): void
    {
        $this->demo();
        $this->as('owner');
        $w = \App\Models\Workspace::where('is_demo', true)->first();
        $this->get('/app/inbox/blibli')->assertOk()->assertSee('belum disambungkan');
        Tenant::set($w);
        AppInstall::create(['app' => 'blibli_chat', 'settings' => ['client' => 'mta-api-x', 'shop' => 'TOQ-1', 'email' => 's@toko.test'], 'secrets' => ['key' => 'kunci-klien', 'secret' => 'kunci-toko'], 'events' => [], 'is_active' => true]);
        Http::fake(['api.blibli.com/*' => Http::sequence()->push(['content' => ['token' => 'OTT1']])->push(['errorCode' => 'ERR-PA403006', 'errorMessage' => 'Toko belum terhubung'], 403)]);
        $this->get('/app/inbox/blibli')->assertOk()->assertDontSee('kunci-klien');
        $this->postJson('/app/inbox/blibli')->assertOk()->assertJson(['url' => 'https://seller.blibli.com/conversations?authToken=OTT1&mode=iframe']);
        Http::assertSent(fn ($r) => $r->hasHeader('Api-Seller-Key', 'kunci-toko') && str_contains($r->url(), 'storeCode=TOQ-1'));
        $this->postJson('/app/inbox/blibli')->assertStatus(422)->assertSee('Toko belum terhubung');
    }
}
