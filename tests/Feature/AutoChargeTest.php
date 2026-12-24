<?php

namespace Tests\Feature;

use App\Models\Contact;
use App\Models\Message;
use App\Models\Order;
use App\Models\Payment;
use App\Models\Subscription;
use App\Models\Workspace;
use App\Services\Subscriptions;
use App\Support\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** Debit kartu otomatis: persetujuan, penagihan, percobaan ulang, dan penghentian. */
class AutoChargeTest extends TestCase
{
    use RefreshDatabase;

    private function begin(array $set = [], array $sec = []): array
    {
        $w = $this->demo();
        $w->putSettings($set);
        $w->putSecrets($sec);
        Tenant::set($w);
        Subscription::query()->delete();
        $k = Contact::whereHas('conversations', fn ($q) => $q->where('kind', 'dm')->whereHas('channel', fn ($c) => $c->where('is_demo', true)))->first();
        $this->travelTo(Carbon::parse('2027-01-10 10:00', 'Asia/Jakarta'));
        $s = Subscription::create(['contact_id' => $k->id, 'name' => 'Iuran', 'items' => [['name' => 'Iuran', 'qty' => 1, 'price' => 100000]], 'amount' => 100000, 'unit' => 'month', 'every' => 1, 'starts_on' => '2027-01-10', 'next_on' => '2027-01-10']);
        Subscriptions::run();

        return [$w, $s->refresh(), Order::where('subscription_id', $s->id)->sole()];
    }

    private function at(Workspace $w, string $t): void
    {
        $this->travelTo(Carbon::parse($t, 'Asia/Jakarta'));
        Tenant::set($w);
        Subscriptions::run();
    }

    private function last(Subscription $s): string
    {
        return (string) Message::whereHas('conversation', fn ($q) => $q->where('contact_id', $s->contact_id))->where('direction', 'out')->latest('id')->value('body');
    }

    public function test_midtrans_menyimpan_kartu_lalu_mendebit_dan_mencoba_ulang(): void
    {
        [$w, $s, $o] = $this->begin(['payment.autocharge' => true], ['midtrans.server_key' => 'kunci']);
        $reply = ['transaction_status' => 'capture', 'fraud_status' => 'accept', 'transaction_id' => 't1', 'status_code' => '200'];
        Http::fake(['app.sandbox.midtrans.com/*' => Http::response(['redirect_url' => 'https://app.sandbox.midtrans.com/snap/x', 'token' => 'x']), 'api.sandbox.midtrans.com/*' => function () use (&$reply) {
            return Http::response($reply);
        }]);
        $this->get('/invoice/'.$o->token)->assertOk()->assertSee('Bayar otomatis dengan kartu');
        $this->post('/invoice/'.$o->token.'/bayar', ['method' => 'midtrans', 'simpan' => 1])->assertRedirect('https://app.sandbox.midtrans.com/snap/x');
        Http::assertSent(fn ($r) => str_contains($r->url(), 'snap/v1') && $r['credit_card']['save_card'] === true && filled($r['user_id']) && $r['enabled_payments'] === ['credit_card']);
        $p = Payment::withoutGlobalScopes()->where('order_id', $o->id)->latest('id')->first();
        $note = fn (Payment $p, array $x) => $x + ['order_id' => $p->reference, 'status_code' => '200', 'gross_amount' => '100000.00', 'transaction_status' => 'capture', 'payment_type' => 'credit_card', 'signature_key' => hash('sha512', $p->reference.'200100000.00kunci')];
        $this->postJson('/bayar/notifikasi/midtrans', ['signature_key' => 'palsu'] + $note($p, ['saved_token_id' => 'curian']))->assertForbidden();
        $this->postJson('/bayar/notifikasi/midtrans', $note($p, ['saved_token_id' => 'tok-1', 'masked_card' => '48111111-1114', 'saved_token_id_expired_at' => '2028-12-31 07:00:00']))->assertOk();
        Tenant::set($w);
        $s->refresh();
        $this->assertTrue($s->auto_charge);
        $this->assertSame(['tok-1', 'kartu berakhiran 1114', 100000.0], [$s->card_token, $s->card_label, $s->card_limit]);
        $this->assertStringNotContainsString('tok-1', (string) DB::table('subscriptions')->where('id', $s->id)->value('card_token'));

        // Sehari sebelumnya diberi tahu, lalu tepat waktu didebit sekali.
        $this->at($w, '2027-02-09 10:00');
        $this->assertStringContainsString('akan didebit', $this->last($s));
        $this->at($w, '2027-02-10 10:00');
        $this->at($w, '2027-02-10 10:05');
        $o2 = Order::where('subscription_id', $s->id)->latest('id')->first();
        $this->assertSame('paid', $o2->payment_status);
        $sent = Http::recorded(fn ($r) => str_ends_with($r->url(), '/v2/charge'));
        $this->assertCount(1, $sent);
        $this->assertSame(['token_id' => 'tok-1', 'initiated_by' => 'merchant'], $sent->first()[0]['credit_card']);
        $this->assertStringContainsString('dibayar otomatis', $this->last($s));

        // Ditolak: dicoba lagi besok dan tiga hari kemudian, lalu debit dimatikan.
        $reply = ['transaction_status' => 'deny', 'status_code' => '202', 'channel_response_message' => 'Dana kurang'];
        $this->at($w, '2027-03-10 10:00');
        $this->assertStringContainsString('belum berhasil', $this->last($s));
        $this->at($w, '2027-03-10 15:00');
        $this->assertCount(2, Http::recorded(fn ($r) => str_ends_with($r->url(), '/v2/charge')));
        $this->at($w, '2027-03-11 11:00');
        $this->at($w, '2027-03-14 12:00');
        $this->assertCount(4, Http::recorded(fn ($r) => str_ends_with($r->url(), '/v2/charge')));
        $s->refresh();
        $this->assertFalse($s->auto_charge);
        $this->assertNull($s->card_token);
        $this->assertStringContainsString('Debit otomatis kami matikan', $this->last($s));
    }

    public function test_hasil_yang_belum_jelas_diperiksa_dulu_sebelum_mendebit_lagi(): void
    {
        [$w, $s] = $this->begin(['payment.autocharge' => true], ['xendit.secret_key' => 'xnd_development_x', 'xendit.callback_token' => 'cb']);
        $s->update(['auto_charge' => true, 'card_provider' => 'xendit', 'card_token' => 'pt-1', 'card_label' => 'kartu', 'card_limit' => 100000]);
        $state = 'ACCEPTING_PAYMENTS';
        Http::fake(['api.xendit.co/v3/payment_requests*' => function () use (&$state) {
            return Http::response(['payment_request_id' => 'pr-1', 'status' => $state]);
        }]);
        $this->at($w, '2027-02-10 10:00');
        $this->at($w, '2027-02-10 10:31');
        $this->assertCount(1, Http::recorded(fn ($r) => $r->method() === 'POST'));
        Http::assertSent(fn ($r) => $r->method() === 'POST' && $r['payment_token_id'] === 'pt-1' && $r['channel_properties']['card_on_file_type'] === 'RECURRING' && $r->hasHeader('api-version', '2024-11-11'));
        $o = Order::where('subscription_id', $s->id)->latest('id')->first();
        $p = $o->payments()->latest('id')->first();
        $this->postJson('/bayar/notifikasi/xendit', ['event' => 'payment.capture', 'data' => ['reference_id' => $p->reference, 'request_amount' => 90000, 'status' => 'SUCCEEDED']], ['x-callback-token' => 'cb'])->assertStatus(422);
        $this->postJson('/bayar/notifikasi/xendit', ['event' => 'payment.capture', 'data' => ['reference_id' => $p->reference, 'request_amount' => 100000, 'status' => 'SUCCEEDED']], ['x-callback-token' => 'cb'])->assertOk();
        $this->assertSame('paid', $o->fresh()->payment_status);
        $this->at($w, '2027-02-10 12:00');
        $this->assertCount(1, Http::recorded(fn ($r) => $r->method() === 'POST'));

        // Jumlah melebihi yang disetujui tidak didebit, tautannya yang dikirim.
        $s->refresh()->update(['items' => [['name' => 'Iuran', 'qty' => 1, 'price' => 150000]], 'amount' => 150000]);
        $this->at($w, '2027-03-10 10:00');
        $this->assertCount(1, Http::recorded(fn ($r) => $r->method() === 'POST'));
        $this->assertStringContainsString('bayar di sini', $this->last($s));
    }

    public function test_pelanggan_menyetujui_dan_menghentikan_sendiri(): void
    {
        [$w, $s, $o] = $this->begin();
        $this->post('/invoice/'.$o->token.'/bayar', ['method' => 'manual', 'simpan' => 1])->assertSessionHas('gagal');
        $to = $this->post('/invoice/'.$o->token.'/bayar', ['method' => 'demo', 'simpan' => 1])->assertRedirect()->headers->get('Location');
        $this->post($to)->assertRedirect();
        $this->assertTrue($s->fresh()->auto_charge);
        $this->get('/invoice/'.$o->token)->assertSee('Debit otomatis menyala');
        $this->at($w, '2027-02-10 10:00');
        $this->assertSame('paid', Order::where('subscription_id', $s->id)->latest('id')->first()->payment_status);
        $this->post('/invoice/'.$o->token.'/debit-berhenti')->assertSessionHas('ok');
        $this->assertNull($s->fresh()->card_token);
        $this->post('/invoice/'.$o->token.'/debit-berhenti')->assertNotFound();
        // Bayar biasa tidak pernah menyimpan kartu.
        Tenant::set($w);
        $this->at($w, '2027-03-10 10:00');
        $o3 = Order::where('subscription_id', $s->id)->latest('id')->first();
        $this->post($this->post('/invoice/'.$o3->token.'/bayar', ['method' => 'demo'])->headers->get('Location'));
        $this->assertFalse($s->fresh()->auto_charge);
    }
}
