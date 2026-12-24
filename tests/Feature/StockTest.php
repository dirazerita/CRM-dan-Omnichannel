<?php

namespace Tests\Feature;

use App\Models\Channel;
use App\Models\Order;
use App\Models\Product;
use App\Models\ProductLink;
use App\Models\ProductVariant;
use App\Models\StockLevel;
use App\Models\Warehouse;
use App\Models\Workspace;
use App\Services\Marketplace;
use App\Services\Orders;
use App\Support\Barcode;
use App\Support\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class StockTest extends TestCase
{
    use RefreshDatabase;

    private function shirt(): Product
    {
        $this->post('/app/produk', ['name' => 'Kaos Uji', 'price' => 80000, 'weight' => 200, 'is_active' => 1, 'has_variants' => 1, 'variants' => [['name' => 'M', 'sku' => 'KU-M', 'stock' => 5], ['name' => 'XL', 'sku' => 'KU-XL', 'price' => 90000, 'stock' => 2, 'weight' => 250]]])->assertSessionHas('ok');
        Tenant::set(Workspace::first());

        return Product::where('name', 'Kaos Uji')->sole();
    }

    public function test_variasi_punya_harga_dan_stok_sendiri_dari_toko_sampai_batal(): void
    {
        $w = $this->demo();
        $this->as('owner');
        $p = $this->shirt();
        [$m, $xl] = [$p->variants[0], $p->variants[1]];
        $this->assertSame([7, 80000.0, 90000.0], [$p->stock, $m->price, $xl->price]);
        try {
            Orders::create(null, [['product_id' => $p->id, 'qty' => 1]]);
            $this->fail('Seharusnya minta variasi');
        } catch (ValidationException $e) {
            $this->assertStringContainsString('Pilih variasi', $e->getMessage());
        }
        Tenant::set(null);
        $this->get('/toko/'.$w->slug)->assertOk()->assertSee('Kaos Uji');
        $buy = fn ($items) => $this->post('/toko/'.$w->slug, ['items' => $items, 'name' => 'Rina', 'phone' => '081311112222', 'address' => 'Jl. Melati 3', 'city' => 'Bandung', 'rate' => '']);
        $buy([$p->id.'-'.$xl->id => 3])->assertSessionHasErrors('items');
        $buy([$p->id.'-'.$xl->id => 2])->assertRedirect();
        Tenant::set($w);
        $o = Order::latest('id')->first();
        $this->assertSame(['Kaos Uji - XL', 180000.0], [$o->items[0]->name, $o->subtotal]);
        $this->assertSame([5, 0], [$p->fresh()->stock, $xl->fresh()->stock]);
        Orders::setStatus($o, 'cancelled');
        $this->assertSame([7, 2], [$p->fresh()->stock, $xl->fresh()->stock]);
        // Menghapus variasi yang pernah terjual hanya menyembunyikannya.
        $this->put('/app/produk/'.$p->id, ['name' => 'Kaos Uji', 'price' => 80000, 'has_variants' => 1, 'variants' => [['id' => $m->id, 'name' => 'M', 'sku' => 'KU-M', 'stock' => 4]]])->assertSessionHas('ok');
        Tenant::set($w);
        $this->assertSame([4, false], [$p->fresh()->stock, $xl->fresh()->is_active]);
    }

    public function test_banyak_gudang_memilih_yang_dekat_dan_cukup_lalu_mengembalikan_ke_asalnya(): void
    {
        $w = $this->demo();
        $this->as('owner');
        Tenant::set($w);
        StockLevel::query()->delete();
        Warehouse::query()->delete();
        $p = Product::create(['name' => 'Gelas', 'price' => 10000, 'stock' => 10]);
        $this->post('/app/gudang', ['name' => 'Jakarta', 'city' => 'Jakarta'])->assertSessionHas('ok');
        $this->post('/app/gudang', ['name' => 'Surabaya', 'city' => 'Surabaya'])->assertSessionHas('ok');
        Tenant::set($w);
        [$jkt, $sby] = Warehouse::orderBy('id')->get()->all();
        $this->assertTrue($jkt->is_main);
        $qty = fn ($x) => (int) StockLevel::where('warehouse_id', $x->id)->where('product_id', $p->id)->value('qty');
        $this->assertSame([10, 0], [$qty($jkt), $qty($sby)]);
        $this->post('/app/gudang/pindah', ['item' => $p->id.'-0', 'from' => $jkt->id, 'to' => $sby->id, 'qty' => 99])->assertSessionHas('gagal');
        $this->post('/app/gudang/pindah', ['item' => $p->id.'-0', 'from' => $jkt->id, 'to' => $sby->id, 'qty' => 4])->assertSessionHas('ok');
        Tenant::set($w);
        $this->assertSame([6, 4, 10], [$qty($jkt), $qty($sby), $p->fresh()->stock]);
        $a = Orders::create(null, [['product_id' => $p->id, 'qty' => 3]], ['ship_city' => 'Kota Surabaya']);
        $this->assertSame([$sby->id, 6, 1], [$a->warehouse_id, $qty($jkt), $qty($sby)]);
        // Stok satu gudang kurang: sisanya diambil dari gudang lain.
        $b = Orders::create(null, [['product_id' => $p->id, 'qty' => 7]], ['ship_city' => 'Surabaya']);
        $this->assertSame([0, 0, 0], [$qty($jkt), $qty($sby), $p->fresh()->stock]);
        Orders::setStatus($b, 'cancelled');
        Orders::setStatus($a, 'cancelled');
        $this->assertSame([6, 4, 10], [$qty($jkt), $qty($sby), $p->fresh()->stock]);
        $this->post('/app/gudang/ubah', ['item' => $p->id.'-0', 'warehouse_id' => $jkt->id, 'mode' => 'jadi', 'qty' => 2])->assertSessionHas('ok');
        Tenant::set($w);
        $this->assertSame([2, 6], [$qty($jkt), $p->fresh()->stock]);
        $this->get('/app/gudang')->assertOk()->assertSee('Hasil hitung ulang');
    }

    public function test_label_kirim_dan_barcode(): void
    {
        $w = $this->demo();
        // "A" = 33, angka pemeriksa (104 + 33) mod 103 = 34.
        $this->assertSame([104, 33, 34, 106], Barcode::codes('A'));
        Tenant::set($w);
        $o = Orders::create(null, [['name' => 'Buku', 'price' => 5000, 'qty' => 2]], ['ship_name' => 'Bu Tini', 'ship_address' => 'Jl. Anggrek 9', 'ship_city' => 'Solo', 'courier' => 'jne', 'awb' => 'JNE123456']);
        $this->as('owner');
        $this->get('/app/pesanan/label?id='.$o->id)->assertOk()->assertSee('Resi JNE123456')->assertSee('Bu Tini')->assertSee('<svg', false)->assertSee('2x')->assertSee('Dibuat Oleh : Harindra Darmawan');
        Tenant::set($w);
        $this->assertNotNull($o->fresh()->label_printed_at);
        $this->get('/app/pesanan/label?id=999999')->assertNotFound();
    }

    public function test_pesanan_shopee_masuk_sekali_stok_berkurang_dan_dikirim_balik(): void
    {
        $w = $this->demo();
        $this->as('owner');
        $p = $this->shirt();
        $v = $p->variants[0];
        $c = Channel::create(['name' => 'Toko Shopee', 'type' => 'shopee', 'is_demo' => false, 'status' => 'connected', 'credentials' => ['partner_id' => '1', 'partner_key' => 'k', 'shop_id' => '2', 'access_token' => 't'], 'settings' => ['sync_orders' => true, 'sync_stock' => true]]);
        $status = 'READY_TO_SHIP';
        Http::fake([
            '*get_item_list*' => Http::response(['response' => ['item' => [['item_id' => 70]], 'has_next_page' => false]]),
            '*get_item_base_info*' => Http::response(['response' => ['item_list' => [['item_id' => 70, 'item_name' => 'Kaos Uji Original', 'has_model' => true]]]]),
            '*get_model_list*' => Http::response(['response' => ['tier_variation' => [['option_list' => [['option' => 'M'], ['option' => 'L']]]], 'model' => [['model_id' => 71, 'tier_index' => [0], 'model_sku' => 'KU-M', 'price_info' => [['current_price' => 85000]], 'stock_info_v2' => ['summary_info' => ['total_available_stock' => 9]]], ['model_id' => 72, 'tier_index' => [1], 'model_sku' => 'LAIN', 'price_info' => [['current_price' => 85000]]]]]]),
            '*get_order_list*' => Http::response(['response' => ['more' => false, 'order_list' => [['order_sn' => 'SN1']]]]),
            '*get_order_detail*' => function () use (&$status) {
                return Http::response(['response' => ['order_list' => [['order_sn' => 'SN1', 'order_status' => $status, 'create_time' => time(), 'pay_time' => time(), 'total_amount' => 175000, 'buyer_user_id' => 88, 'buyer_username' => 'sari88', 'recipient_address' => ['name' => 'S***i', 'phone' => '******12', 'full_address' => 'Jl. ****', 'city' => 'KOTA MALANG'], 'shipping_carrier' => 'SPX', 'actual_shipping_fee' => 10000,
                    'item_list' => [['item_id' => 70, 'item_name' => 'Kaos Uji Original', 'model_id' => 71, 'model_name' => 'M', 'model_sku' => 'KU-M', 'model_quantity_purchased' => 2, 'model_discounted_price' => 85000]]]]]]);
            },
            '*update_stock*' => Http::response(['response' => ['failure_list' => [], 'success_list' => []]]),
        ]);
        $this->assertSame([2, 1], Marketplace::listings($c));
        $l = ProductLink::where('model_id', '71')->sole();
        $this->assertSame([$v->id, 'Kaos Uji Original - M', 9], [$l->variant_id, $l->name, $l->remote_stock]);
        Marketplace::run();
        $o = Order::where('external_id', 'SN1')->sole();
        $this->assertSame(['paid', 'processing', 175000.0, 'marketplace', 'sari88'], [$o->payment_status, $o->status, $o->total, $o->source, $o->contact->name]);
        $this->assertSame([3, 5], [$v->fresh()->stock, $p->fresh()->stock]);
        $this->assertNull($o->contact->phone);
        Http::assertSent(fn ($r) => str_contains($r->url(), 'update_stock') && $r['stock_list'][0] === ['model_id' => 71, 'seller_stock' => [['stock' => 3]]]);
        $status = 'COMPLETED';
        Marketplace::pull($c->fresh());
        $this->assertSame([1, 'completed', 3], [Order::where('external_id', 'SN1')->count(), $o->fresh()->status, $v->fresh()->stock]);
        $this->assertSame(3, $l->fresh()->remote_stock);
        // Tidak ada yang dikirim lagi bila stoknya sama.
        $this->assertSame(0, Marketplace::push($c->fresh()));
    }

    public function test_format_pesanan_tiktok_shop_dan_lazada(): void
    {
        Tenant::set($this->demo());
        $t = Channel::create(['name' => 'TT', 'type' => 'tiktokshop', 'is_demo' => false, 'credentials' => ['app_key' => 'a', 'app_secret' => 'b', 'access_token' => 'c', 'shop_cipher' => 'd']]);
        $z = Channel::create(['name' => 'LZ', 'type' => 'lazada', 'is_demo' => false, 'credentials' => ['app_key' => 'a', 'app_secret' => 'b', 'access_token' => 'c']]);
        Http::fake([
            '*/order/202309/orders/search*' => Http::response(['code' => 0, 'data' => ['orders' => [['id' => 'T1', 'status' => 'IN_TRANSIT', 'user_id' => 'u1', 'create_time' => time(), 'payment' => ['total_amount' => '61000', 'shipping_fee' => '1000'], 'recipient_address' => ['name' => 'Joko'], 'tracking_number' => 'JX1', 'shipping_provider' => 'J&T', 'line_items' => array_fill(0, 2, ['product_id' => 'p', 'sku_id' => 's', 'seller_sku' => 'X', 'product_name' => 'Tas', 'sku_name' => 'Hitam', 'sale_price' => '30000'])]]]]),
            '*/rest/orders/get*' => Http::response(['code' => '0', 'data' => ['orders' => [['order_id' => 5, 'statuses' => ['canceled'], 'price' => '20,000.00', 'shipping_fee' => 0, 'customer_first_name' => 'Ani']]]]),
            '*/rest/orders/items/get*' => Http::response(['code' => '0', 'data' => [['order_id' => 5, 'order_items' => [['name' => 'Mug', 'sku' => 'M1', 'sku_id' => 9, 'paid_price' => 20000]]]]]),
        ]);
        Marketplace::pull($t);
        Marketplace::pull($z);
        $a = Order::where('external_id', 'T1')->sole();
        $this->assertSame(['shipped', 'paid', 'JX1', 2.0, 'Tas Hitam'], [$a->status, $a->payment_status, $a->awb, (float) $a->items[0]->qty, $a->items[0]->name]);
        $b = Order::where('external_id', '5')->sole();
        $this->assertSame(['cancelled', 'unpaid', 20000.0], [$b->status, $b->payment_status, $b->total]);
    }

    public function test_pesanan_contoh_hanya_di_kanal_demo(): void
    {
        $w = $this->demo();
        Tenant::set($w);
        $c = Channel::where('type', 'shopee')->where('is_demo', true)->first() ?? Channel::create(['name' => 'Shopee demo', 'type' => 'shopee', 'is_demo' => true]);
        $this->as('owner');
        $this->post('/app/marketplace/'.$c->id, ['type' => 'contoh'])->assertSessionHas('ok');
        Tenant::set($w);
        $this->assertStringStartsWith('CONTOH-', Order::where('channel_id', $c->id)->latest('id')->value('external_id'));
        $this->get('/app/marketplace')->assertOk()->assertSee('masih demo');
        Http::assertNothingSent();
    }
}
