<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\Contact;
use App\Models\Deal;
use App\Models\Order;
use App\Models\Payment;
use App\Models\Product;
use App\Models\Quote;
use App\Models\Service;
use App\Models\Voucher;
use App\Services\Bookings;
use App\Services\Orders;
use App\Support\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class CommerceTest extends TestCase
{
    use RefreshDatabase;

    private function toko(): \App\Models\Workspace
    {
        $w = $this->shop('Toko Uji');
        $w->putSettings(['store.on' => true, 'store.flat_shipping' => 10000, 'store.bank_accounts' => 'BCA 123 a.n. Toko']);
        Tenant::set($w->fresh());

        return $w->fresh();
    }

    private function cart(Product $p, int $qty = 2, array $x = []): array
    {
        return $x + ['items' => [$p->id => $qty], 'name' => 'Sari', 'phone' => '0812-3456-7890', 'address' => 'Jl. Melati 1', 'city' => 'Surabaya', 'price' => 1, 'shipping_cost' => 0];
    }

    public function test_belanja_di_toko_memakai_harga_server_dan_mengurangi_stok(): void
    {
        $w = $this->toko();
        $p = Product::create(['name' => 'Kopi', 'price' => 50000, 'stock' => 3, 'weight' => 200, 'is_active' => true]);
        $this->post('/toko/'.$w->slug, $this->cart($p))->assertRedirect();
        $o = Order::firstOrFail();
        $this->assertEquals(100000, $o->subtotal);
        $this->assertEquals($o->subtotal + $o->shipping_cost, $o->total);
        $this->assertSame(1, $p->fresh()->stock);
        $this->assertSame('6281234567890', $o->contact->phone);
        $this->from('/toko/'.$w->slug)->post('/toko/'.$w->slug, $this->cart($p))->assertSessionHasErrors('items');
        $this->assertSame(1, Order::count());
        Orders::setStatus($o, 'cancelled');
        $this->assertSame(3, $p->fresh()->stock);
    }

    public function test_voucher_punya_batas(): void
    {
        $this->toko();
        $p = Product::create(['name' => 'Kopi', 'price' => 50000, 'is_active' => true]);
        Voucher::create(['code' => 'HEMAT', 'type' => 'percent', 'value' => 10, 'max_discount' => 4000, 'min_order' => 50000, 'quota' => 1, 'is_active' => true]);
        $o = Orders::create(null, [['product_id' => $p->id, 'qty' => 1]], ['voucher_code' => 'hemat']);
        $this->assertEquals([4000, 46000], [$o->discount, $o->total]);
        $this->expectException(\Illuminate\Validation\ValidationException::class);
        Orders::create(null, [['product_id' => $p->id, 'qty' => 1]], ['voucher_code' => 'HEMAT']);
    }

    public function test_midtrans_menolak_tanda_tangan_dan_jumlah_yang_salah(): void
    {
        Http::fake(['app.sandbox.midtrans.com/*' => Http::response(['token' => 'tok', 'redirect_url' => 'https://app.sandbox.midtrans.com/x'], 201)]);
        $w = $this->toko();
        $w->putSecrets(['midtrans.server_key' => 'SB-kunci']);
        Tenant::set($w->fresh());
        $o = Orders::create(Contact::create(['name' => 'Sari']), [['name' => 'Jasa', 'price' => 75000, 'qty' => 1]]);
        $this->post($o->url().'/bayar', ['method' => 'midtrans'])->assertRedirect('https://app.sandbox.midtrans.com/x');
        Http::assertSent(fn ($r) => $r['transaction_details']['gross_amount'] === 75000);
        $ref = Payment::value('reference');
        $n = fn ($amount, $key = 'SB-kunci') => ['order_id' => $ref, 'status_code' => '200', 'gross_amount' => $amount, 'transaction_status' => 'settlement', 'payment_type' => 'qris', 'signature_key' => hash('sha512', $ref.'200'.$amount.$key)];
        Tenant::set(null);
        $this->postJson('/bayar/notifikasi/midtrans', $n('75000.00', 'palsu'))->assertForbidden();
        $this->postJson('/bayar/notifikasi/midtrans', $n('1000.00'))->assertStatus(422);
        $this->assertSame('unpaid', $o->fresh()?->payment_status ?? Order::withoutGlobalScopes()->find($o->id)->payment_status);
        $this->postJson('/bayar/notifikasi/midtrans', $n('75000.00'))->assertOk();
        $this->postJson('/bayar/notifikasi/midtrans', $n('75000.00'))->assertOk();
        $this->assertSame('paid', Order::withoutGlobalScopes()->find($o->id)->payment_status);
    }

    public function test_xendit_memeriksa_token_callback(): void
    {
        Http::fake(['api.xendit.co/*' => Http::response(['payment_session_id' => 'ps-1', 'payment_link_url' => 'https://xen.to/x'])]);
        $w = $this->toko();
        $w->putSecrets(['xendit.secret_key' => 'xnd_development_x', 'xendit.callback_token' => 'cb']);
        Tenant::set($w->fresh());
        $o = Orders::create(Contact::create(['name' => 'Sari']), [['name' => 'Jasa', 'price' => 20000, 'qty' => 1]]);
        $this->post($o->url().'/bayar', ['method' => 'xendit'])->assertRedirect('https://xen.to/x');
        $b = ['event' => 'payment_session.completed', 'data' => ['reference_id' => Payment::value('reference'), 'amount' => 20000, 'status' => 'COMPLETED']];
        $this->postJson('/bayar/notifikasi/xendit', $b, ['x-callback-token' => 'salah'])->assertForbidden();
        $this->postJson('/bayar/notifikasi/xendit', $b, ['x-callback-token' => 'cb'])->assertOk();
        $this->assertSame('paid', Order::withoutGlobalScopes()->find($o->id)->payment_status);
    }

    public function test_bayar_simulasi_hanya_di_ruang_kerja_contoh(): void
    {
        $this->toko();
        $o = Orders::create(null, [['name' => 'Jasa', 'price' => 20000, 'qty' => 1]]);
        $this->from($o->url())->post($o->url().'/bayar', ['method' => 'demo'])->assertSessionHas('gagal');
        $this->assertSame(0, Payment::count());
    }

    public function test_booking_tidak_bisa_dobel_dan_hanya_jam_yang_ditawarkan(): void
    {
        $w = $this->toko();
        $s = Service::create(['name' => 'Potong', 'duration' => 60, 'buffer' => 0, 'price' => 50000, 'deposit' => 0, 'capacity' => 1, 'is_active' => true]);
        $day = now('Asia/Jakarta')->addDay();
        while (! Bookings::slots($s, $day->toDateString())) {
            $day->addDay();
        }
        $jam = Bookings::slots($s, $day->toDateString())[0];
        $d = ['service_id' => $s->id, 'date' => $day->toDateString(), 'time' => $jam, 'name' => 'Sari', 'phone' => '081234567890'];
        $this->post('/booking/'.$w->slug, $d)->assertRedirect();
        $this->from('/booking/'.$w->slug)->post('/booking/'.$w->slug, ['name' => 'Budi', 'phone' => '081234567891'] + $d)->assertSessionHas('gagal');
        $this->post('/booking/'.$w->slug, ['time' => '03:17'] + $d)->assertSessionHas('gagal');
        $this->assertSame(1, Booking::count());
        $this->assertSame($jam, Booking::first()->starts_at->timezone('Asia/Jakarta')->format('H:i'));
    }

    public function test_penawaran_ditandatangani_pelanggan_dan_tidak_bisa_diubah_lagi(): void
    {
        $w = $this->toko();
        $this->actingAs($this->owner($w));
        $k = Contact::create(['name' => 'Sari', 'phone' => '6281234567890']);
        $this->post('/app/deal', ['title' => 'Proyek', 'contact_id' => $k->id, 'value' => 1000000])->assertSessionHasNoErrors();
        $deal = Deal::firstOrFail();
        $this->assertSame('open', $deal->status);
        $this->post('/app/penawaran', ['contact_id' => $k->id, 'deal_id' => $deal->id, 'title' => 'Penawaran proyek', 'tax_rate' => 0, 'valid_until' => now()->addWeek()->toDateString(), 'items' => [['name' => 'Jasa', 'qty' => 2, 'price' => 500000]]])->assertSessionHasNoErrors();
        $q = Quote::firstOrFail();
        $this->assertEquals(1000000, $q->total);
        $q->update(['status' => 'sent']);
        auth()->logout();
        $this->get('/penawaran/'.$q->token)->assertOk()->assertSee('Penawaran proyek');
        $this->from('/penawaran/'.$q->token)->post('/penawaran/'.$q->token, ['accept' => 1, 'signed_name' => 'Sari'])->assertSessionHasErrors('signature');
        $this->post('/penawaran/'.$q->token, ['accept' => 1, 'signed_name' => 'Sari', 'signature' => 'data:image/png;base64,AAAA'])->assertSessionHas('ok');
        $this->assertSame(['accepted', 'Sari'], [$q->fresh()->status, $q->fresh()->signed_name]);
        $this->from('/penawaran/'.$q->token)->post('/penawaran/'.$q->token, ['accept' => 0])->assertSessionHas('gagal');
        $this->assertSame('accepted', $q->fresh()->status);
    }

    public function test_tagihan_diingatkan_sekali_lalu_dibatalkan_dan_stok_kembali(): void
    {
        $w = $this->toko();
        $w->putSettings(['store.remind_hours' => 2, 'store.cancel_hours' => 24, 'campaign.quiet_from' => '', 'campaign.quiet_to' => '']);
        Tenant::set($w->fresh());
        $ch = $this->channel('telegram', [], ['is_demo' => true]);
        \App\Omni\Inbound::process($ch, [new \App\Omni\InboundMessage(userId: '9', externalId: 'm1', text: 'Halo', name: 'Sari')]);
        $v = \App\Models\Conversation::first();
        $p = Product::create(['name' => 'Kopi', 'price' => 50000, 'stock' => 3, 'is_active' => true]);
        $o = Orders::create($v->contact, [['product_id' => $p->id, 'qty' => 1]], ['conversation_id' => $v->id, 'source' => 'chat']);
        $this->assertSame(0, Orders::chase());
        $this->travel(3)->hours();
        $this->assertSame(1, Orders::chase());
        $this->assertSame(0, Orders::chase());
        $this->assertStringContainsString('masih menunggu pembayaran', $v->messages()->latest('id')->value('body'));
        $this->assertSame(2, $p->fresh()->stock);
        $this->travel(22)->hours();
        Orders::chase();
        $this->assertSame('cancelled', $o->fresh()->status);
        $this->assertSame(3, $p->fresh()->stock);
    }

    public function test_kalender_pribadi_hanya_lewat_alamat_yang_benar(): void
    {
        $w = $this->toko();
        $u = $this->owner($w);
        \App\Models\Task::create(['title' => 'Telepon Sari, jam 9', 'type' => 'call', 'user_id' => $u->id, 'due_at' => now()->addDay()]);
        $url = \App\Http\Controllers\PublicSite\CalendarController::url($u, $w);
        Tenant::set(null);
        $this->assertStringContainsString('SUMMARY:Telepon Sari\, jam 9', $this->get($url)->assertOk()->assertHeader('Content-Type', 'text/calendar; charset=utf-8')->getContent());
        $this->get($url.'x')->assertForbidden();
        $u->update(['password' => bcrypt('baru-sekali')]);
        $this->get($url)->assertNotFound();
    }
}
