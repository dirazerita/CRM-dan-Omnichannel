<?php

namespace Tests\Feature;

use App\Integrations\Catalog;
use App\Integrations\Sender;
use App\Integrations\Shops;
use App\Models\AppInstall;
use App\Models\Contact;
use App\Models\Order;
use App\Models\Product;
use App\Services\EventBus;
use App\Services\Orders;
use App\Services\Stock;
use App\Support\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** Toko aplikasi dengan server tiruan. */
class AppStoreTest extends TestCase
{
    use RefreshDatabase;

    public function test_semua_aplikasi_bisa_dipasang_dan_mengirim(): void
    {
        $w = $this->demo();
        $this->as('owner');
        Http::fake(['account.accurate.id/*' => Http::response(['d' => ['database' => ['host' => 'https://zeus.accurate.id']]]), '*' => Http::response(['ok' => true, 's' => true])]);
        $val = ['url' => 'https://hook.uji/rahasia-abc', 'token' => 'tok', 'key' => 'k-us21', 'list' => '7', 'chat_id' => '-1', 'base' => 'app1', 'table' => 'Lead', 'database' => 'db1', 'secret' => 's', 'measurement_id' => 'G-1', 'shop' => 'uji', 'email' => 'agen@uji.test', 'client' => 'klien', 'customer' => 'C.1', 'item' => 'JASA'];
        foreach (Catalog::all() as $k => $a) {
            $this->get('/app/aplikasi/'.$k)->assertOk()->assertSee($a['name']);
            $this->post('/app/aplikasi/'.$k, ['f' => collect($a['fields'])->mapWithKeys(fn ($f) => [$f[0] => $val[$f[0]]])->all(), 'events' => $a['events'], 'is_active' => 1])->assertSessionHasNoErrors()->assertSessionHas('ok');
        }
        // Rahasia tersimpan terenkripsi dan tidak tampil lagi di halaman.
        $this->assertStringNotContainsString('rahasia-abc', DB::table('app_installs')->where('app', 'slack')->value('secrets'));
        $this->get('/app/aplikasi/slack')->assertDontSee('rahasia-abc')->assertSee('Sudah terisi');
        Tenant::set($w);
        $o = Orders::create(Contact::create(['name' => '=HYPERLINK("x")', 'phone' => '6281200001111', 'email' => 'beli@contoh.com']), [['name' => 'Kopi', 'qty' => 2, 'price' => 50000]]);
        $p = EventBus::payload('order.paid', ['order' => $o->fresh(), 'contact' => $o->contact]);
        foreach (AppInstall::get()->filter(fn ($x) => Catalog::get($x->app)['kind'] === 'event') as $x) {
            $this->assertTrue(Sender::deliver($x, $p), $x->app.': '.$x->fresh()->last_error);
        }
        $sent = fn ($re, $cb) => Http::assertSent(fn ($r) => str_contains($r->url(), $re) && $cb($r));
        $sent('api.telegram.org/bottok/sendMessage', fn ($r) => str_contains($r['text'], 'Rp100.000'));
        $sent('us21.api.mailchimp.com', fn ($r) => $r['status_if_new'] === 'pending');
        $sent('google-analytics.com', fn ($r) => $r['events'][0]['params']['value'] == 100000 && ! str_contains($r->body(), 'beli@contoh.com'));
        $sent('hook.uji', fn ($r) => isset($r['row']) && str_starts_with($r['row'][1], "'="));
        $sent('api.notion.com', fn ($r) => $r['parent']['database_id'] === 'db1');
        $this->as('cs');
        $this->get('/app/aplikasi')->assertForbidden();
    }

    public function test_galat_dicatat_tanpa_membocorkan_alamat_webhook(): void
    {
        $w = $this->demo();
        $this->as('owner');
        $this->post('/app/aplikasi/slack', ['f' => ['url' => 'http://hook.uji/x'], 'events' => ['order.paid']])->assertSessionHasErrors('f.url');
        $this->post('/app/aplikasi/slack', ['f' => ['url' => 'https://hook.uji/rahasia-abc'], 'events' => ['form.submitted'], 'is_active' => 1])->assertSessionHas('ok');
        Http::fake(['hook.uji/*' => Http::sequence()->push('no_service rahasia https://hook.uji/rahasia-abc', 404)->push('ok')]);
        $this->post('/app/aplikasi/slack/aksi', ['do' => 'test'])->assertSessionHas('gagal');
        Tenant::set($w);
        $e = AppInstall::where('app', 'slack')->value('last_error');
        $this->assertStringContainsString('404', $e);
        $this->assertStringNotContainsString('rahasia-abc', $e);
        EventBus::fire('order.paid', []);
        Http::assertSentCount(1);
        EventBus::fire('form.submitted', ['data' => ['Nama' => 'Uji']]);
        Http::assertSentCount(2);
        $this->assertNull(AppInstall::where('app', 'slack')->value('last_error'));
    }

    public function test_woocommerce_menarik_produk_dan_pesanan_lalu_mengirim_stok(): void
    {
        $w = $this->demo();
        $this->as('owner');
        $this->post('/app/aplikasi/woocommerce', ['f' => ['url' => 'https://toko.uji', 'key' => 'ck', 'secret' => 'cs'], 'sync_stock' => 1, 'is_active' => 1])->assertSessionHas('ok');
        $order = ['id' => 55, 'number' => '55', 'status' => 'processing', 'date_paid_gmt' => '2026-12-24T01:00:00', 'total' => '210000', 'shipping_total' => '10000', 'billing' => ['first_name' => 'Tari', 'last_name' => 'W', 'phone' => '0812-0000-2222', 'email' => 'tari@contoh.com', 'address_1' => 'Jl. A', 'city' => 'Solo'], 'shipping' => ['address_1' => '', 'city' => ''], 'line_items' => [['name' => 'Topi - Merah', 'sku' => 'TP-M', 'quantity' => 2, 'total' => '200000']]];
        Http::fake([
            '*/products/9/variations*' => Http::response([['id' => 91, 'sku' => 'TP-M', 'price' => '100000', 'manage_stock' => true, 'stock_quantity' => 8, 'attributes' => [['option' => 'Merah']]], ['id' => 92, 'sku' => 'TP-B', 'price' => '110000', 'manage_stock' => true, 'stock_quantity' => 3, 'attributes' => [['option' => 'Biru']]]]),
            '*/products?*' => Http::response([['id' => 9, 'type' => 'variable', 'name' => 'Topi', 'sku' => '', 'price' => '100000', 'short_description' => '<p>Topi</p>', 'description' => ''], ['id' => 10, 'type' => 'simple', 'name' => 'Tanpa SKU', 'sku' => '', 'price' => '1', 'manage_stock' => false, 'stock_quantity' => null, 'short_description' => '', 'description' => '']]),
            '*/orders?*' => Http::sequence()->push([$order])->push([['status' => 'cancelled'] + $order])->whenEmpty(Http::response([])),
            '*/variations/9*' => Http::response(['id' => 91]),
        ]);
        $this->post('/app/aplikasi/woocommerce/aksi', ['do' => 'products'])->assertSessionHas('ok', '1 produk baru, 2 SKU terpasang, 1 dilewati karena tidak punya SKU');
        Tenant::set($w);
        $p = Product::where('name', 'Topi')->sole();
        $this->assertSame(11, $p->stock);
        $a = AppInstall::where('app', 'woocommerce')->first();
        Shops::orders($a);
        $o = Order::where('source', 'woocommerce')->sole();
        $this->assertSame([210000.0, 'paid', 'processing', '6281200002222'], [$o->total, $o->payment_status, $o->status, $o->contact->phone]);
        $this->assertSame(9, $p->fresh()->stock);
        // Toko asal sudah mengurangi stoknya sendiri, jadi tidak dikirim ulang.
        $this->assertSame(0, Shops::stock($a->fresh()));
        Shops::orders($a->fresh());
        $this->assertSame(1, Order::where('source', 'woocommerce')->count());
        $this->assertSame('cancelled', $o->fresh()->status);
        Stock::move($p->fresh(), $p->variants()->where('sku', 'TP-B')->first(), 5, 'in', null, null, 'Masuk');
        $this->assertGreaterThanOrEqual(1, Shops::stock($a->fresh()));
        Http::assertSent(fn ($r) => $r->method() === 'PUT' && str_ends_with($r->url(), '/variations/92') && $r['stock_quantity'] === 8);
    }

    public function test_shopify_memakai_graphql(): void
    {
        $w = $this->demo();
        Tenant::set($w);
        $a = AppInstall::create(['app' => 'shopify', 'settings' => ['shop' => 'uji', 'sync_stock' => true], 'secrets' => ['token' => 'shpat'], 'events' => []])->fresh();
        $money = fn ($n) => ['shopMoney' => ['amount' => (string) $n]];
        Http::fake(['uji.myshopify.com/*' => function ($r) use ($money) {
            return Http::response(['data' => match (true) {
                str_contains($r['query'], 'products(') => ['products' => ['pageInfo' => ['hasNextPage' => false, 'endCursor' => null], 'nodes' => [['id' => 'gid://p/1', 'title' => 'Syal', 'description' => 'Hangat', 'variants' => ['nodes' => [['title' => 'Default Title', 'sku' => 'SY-1', 'price' => '75000', 'inventoryQuantity' => 6, 'inventoryItem' => ['id' => 'gid://i/1', 'tracked' => true]]]]]]]],
                str_contains($r['query'], 'orders(') => ['orders' => ['pageInfo' => ['hasNextPage' => false, 'endCursor' => null], 'nodes' => [['id' => 'gid://o/1', 'name' => '#1001', 'displayFinancialStatus' => 'PAID', 'displayFulfillmentStatus' => 'FULFILLED', 'cancelledAt' => null, 'email' => 'u@contoh.com', 'phone' => null, 'totalPriceSet' => $money(75000), 'totalShippingPriceSet' => $money(0), 'shippingAddress' => ['name' => 'Ujang', 'phone' => '08123', 'address1' => 'Jl', 'address2' => null, 'city' => 'Bogor'], 'fulfillments' => [['trackingInfo' => [['number' => 'JX1', 'company' => 'JNT']]]], 'lineItems' => ['nodes' => [['title' => 'Syal', 'variantTitle' => null, 'sku' => 'SY-1', 'quantity' => 1, 'originalUnitPriceSet' => $money(75000)]]]]]]],
                str_contains($r['query'], 'locations') => ['locations' => ['nodes' => [['id' => 'gid://l/1']]]], default => ['inventorySetQuantities' => ['userErrors' => []]],
            }]);
        }]);
        $this->assertSame(['new' => 1, 'linked' => 1, 'skipped' => 0], Shops::products($a));
        $this->assertSame(1, Shops::orders($a->fresh()));
        $o = Order::where('source', 'shopify')->sole();
        $this->assertSame(['shipped', 'JX1', 'paid'], [$o->status, $o->awb, $o->payment_status]);
        $p = Product::where('sku', 'SY-1')->sole();
        $this->assertSame(5, $p->stock);
        Stock::move($p, null, 10, 'in', null, null, 'Masuk');
        $this->assertSame(1, Shops::stock($a->fresh()));
        Http::assertSent(fn ($r) => str_contains($r['query'], 'inventorySetQuantities') && data_get($r->data(), 'variables.i.quantities.0.quantity') === 15 && $r->hasHeader('X-Shopify-Access-Token', 'shpat'));
    }
}
