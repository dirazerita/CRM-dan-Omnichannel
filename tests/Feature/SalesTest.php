<?php

namespace Tests\Feature;

use App\Models\Contact;
use App\Models\Deal;
use App\Models\Message;
use App\Models\Order;
use App\Models\Pipeline;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\User;
use App\Models\Visit;
use App\Models\Workspace;
use App\Services\Deals;
use App\Services\Orders;
use App\Services\Reports;
use App\Services\Setup;
use App\Services\Subscriptions;
use App\Services\WinModel;
use App\Support\Geo;
use App\Support\Quota;
use App\Support\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Tests\TestCase;

/** Kunjungan, kredit dan komisi, prediksi, langganan, dan batas paket. */
class SalesTest extends TestCase
{
    use RefreshDatabase;

    public function test_titik_pelanggan_jarak_dan_rute(): void
    {
        $this->assertSame([-6.2, 106.81], Geo::parse('-6.2, 106.81'));
        $this->assertSame([-6.91, 107.61], Geo::parse('https://www.google.com/maps/place/Toko/@-6.95,107.60,15z/data=!3m1!4b1!4m5!3d-6.91!4d107.61'));
        $this->assertNull(Geo::parse('Jalan Merdeka 10'));
        $this->assertEqualsWithDelta(111195, Geo::meters(0, 0, 1, 0), 200);
        $w = $this->demo();
        $u = $this->as('sales');
        Tenant::set($w);
        Visit::query()->delete();
        $ids = [];
        foreach ([[-6.2, 106.83], [-6.2, 106.81], [-6.2, 106.82], null] as $i => $p) {
            $k = Contact::create(['name' => 'Toko '.$i] + ($p ? ['lat' => $p[0], 'lng' => $p[1]] : []));
            $ids[] = Visit::create(['user_id' => $u->id, 'contact_id' => $k->id, 'planned_at' => now()])->id;
        }
        $x = $this->getJson('/app/kunjungan/rute?lat=-6.2&lng=106.80')->assertOk()->json();
        $this->assertSame([$ids[1], $ids[2], $ids[0]], array_column($x['stops'], 'id'));
        $this->assertSame('Toko 3', $x['missing'][0]['name']);
        $this->assertStringContainsString('waypoints=-6.2%2C106.81%7C-6.2%2C106.82', $x['links'][0]);

        $in = fn ($id, $lat, $acc = 10) => $this->postJson('/app/kunjungan/masuk', ['visit_id' => $id, 'lat' => $lat, 'lng' => 106.81, 'accuracy' => $acc, 'client_uuid' => (string) Str::uuid()]);
        $in($ids[1], -6.21)->assertOk()->assertJsonPath('text', 'Check-in tercatat, tetapi 1,1 km dari titik pelanggan');
        Tenant::set($w);
        $this->assertTrue((bool) Visit::find($ids[1])->is_outside);
        $png = 'data:image/png;base64,'.base64_encode(base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg=='));
        $this->postJson('/app/kunjungan/'.$ids[1].'/keluar', ['result' => 'Setuju', 'signature' => $png])->assertStatus(422);
        $this->postJson('/app/kunjungan/'.$ids[1].'/keluar', ['result' => 'Setuju', 'signature' => $png, 'signer_name' => 'Bu Rina'])->assertOk();
        Tenant::set($w);
        $v = Visit::find($ids[1]);
        $this->assertSame('Bu Rina', $v->signer_name);
        \Storage::disk('public')->assertExists($v->signature_path);
        // Kunjungan pertama dengan GPS tepat menjadi titik pelanggan; mode ketat menolak yang jauh.
        $in($ids[3], -6.25)->assertOk();
        Tenant::set($w);
        $this->assertSame(-6.25, (float) Visit::find($ids[3])->contact->lat);
        $w->fresh()->putSettings(['sales.visit_strict' => true]);
        $in($ids[0], -6.5)->assertStatus(422);
    }

    public function test_kredit_deal_dibagi_untuk_target_dan_komisi(): void
    {
        $w = $this->demo();
        $this->as('owner');
        Tenant::set($w);
        Deal::query()->delete();
        \App\Models\Target::query()->delete();
        [$a, $b] = [User::where('email', 'sales@demo.test')->first(), User::where('email', 'cs@demo.test')->first()];
        $d = Deals::create(['title' => 'Besar', 'value' => 10_000_000, 'owner_id' => $a->id]);
        $this->post('/app/deal/'.$d->id.'/kredit', ['splits' => [['user_id' => $a->id, 'percent' => 60], ['user_id' => $b->id, 'percent' => 30]]])->assertSessionHasErrors('splits');
        $this->post('/app/deal/'.$d->id.'/kredit', ['splits' => [['user_id' => $a->id, 'percent' => 60], ['user_id' => $b->id, 'percent' => 40]]])->assertSessionHas('ok');
        Tenant::set($w->fresh());
        Tenant::get()->putSettings(['sales.commission_rate' => 2]);
        \App\Models\Target::create(['user_id' => $b->id, 'period' => now(tz())->format('Y-m'), 'metric' => 'won_value', 'value' => 8_000_000, 'commission_rate' => 5]);
        Deals::close($d->fresh(), true);
        $x = collect(Reports::commission(now()->subDay(), now()->addDay()))->keyBy(fn ($r) => $r['user']->id);
        $this->assertSame([120000.0, 200000.0], [$x[$a->id]['commission'], $x[$b->id]['commission']]);
        $this->get('/app/laporan/komisi')->assertOk()->assertSee('Rp200.000');
        $this->get('/app/laporan/tim')->assertOk()->assertSee('50%');
        $this->as('cs');
        $this->post('/app/deal/'.$d->id.'/kredit', [])->assertForbidden();
    }

    public function test_prediksi_menang_belajar_dari_riwayat(): void
    {
        $w = $this->demo();
        Tenant::set($w);
        Deal::query()->delete();
        Cache::flush();
        $st = Pipeline::first()->stages;
        $mk = fn ($src, $status, $i) => Deal::create(['title' => 'D'.$i, 'pipeline_id' => $st[0]->pipeline_id, 'stage_id' => $st[1]->id, 'value' => 1_000_000 + $i, 'source' => $src, 'status' => $status, 'closed_at' => $status === 'open' ? null : now()->subDays(100 - $i), 'stage_entered_at' => now()]);
        $this->assertFalse(WinModel::explain($mk('ad', 'open', 0))['learned']);
        Cache::flush();
        for ($i = 1; $i <= 40; $i++) {
            $mk($i % 2 ? 'ad' : 'toko', $i % 2 ? ($i % 10 === 1 ? 'won' : 'lost') : ($i % 10 === 0 ? 'lost' : 'won'), $i);
        }
        $good = WinModel::explain($mk('toko', 'open', 41));
        $bad = WinModel::explain($mk('ad', 'open', 42));
        $this->assertTrue($good['learned']);
        $this->assertGreaterThan(60, $good['chance']);
        $this->assertLessThan(40, $bad['chance']);
        $this->assertGreaterThan(60, $good['hit']);
        $this->assertStringContainsString('Sumber', $good['reasons'][0]['text']);
    }

    public function test_langganan_menagih_tepat_sekali_tiap_periode(): void
    {
        $w = $this->demo();
        $this->as('owner');
        Tenant::set($w);
        Subscription::query()->delete();
        $k = Contact::whereHas('conversations', fn ($q) => $q->where('kind', 'dm')->whereHas('channel', fn ($c) => $c->where('is_demo', true)))->first();
        $this->travelTo(\Carbon\Carbon::parse('2027-01-31 10:00', 'Asia/Jakarta'));
        $this->post('/app/langganan', ['contact_id' => $k->id, 'name' => 'Iuran', 'unit' => 'month', 'every' => 1, 'starts_on' => '2027-01-31', 'items' => [['name' => 'Iuran', 'qty' => 2, 'price' => 50000, 'discount' => 10]]])->assertSessionHas('ok');
        Tenant::set($w);
        $s = Subscription::first();
        $this->assertSame(90000.0, $s->amount);
        $this->assertSame(1, Subscriptions::run());
        $this->assertSame(0, Subscriptions::run());
        $o = Order::where('subscription_id', $s->id)->sole();
        $this->assertSame([90000.0, 'langganan'], [$o->total, $o->source]);
        $this->assertStringContainsString($o->url(), (string) Message::where('conversation_id', $o->conversation_id)->latest('id')->value('body'));
        $this->assertSame('2027-02-28', $s->fresh()->next_on->toDateString());
        $this->travelTo(\Carbon\Carbon::parse('2027-02-28 10:00', 'Asia/Jakarta'));
        Subscriptions::run();
        $this->assertSame('2027-03-31', $s->fresh()->next_on->toDateString());
        // Dijeda lalu dilanjutkan: bulan yang terlewat tidak ditagih.
        $this->post('/app/langganan/'.$s->id, ['do' => 'pause']);
        $this->travelTo(\Carbon\Carbon::parse('2027-06-10 10:00', 'Asia/Jakarta'));
        $this->post('/app/langganan/'.$s->id, ['do' => 'resume'])->assertSessionHas('ok');
        Tenant::set($w);
        $this->assertSame('2027-06-30', $s->fresh()->next_on->toDateString());
        $this->assertSame(2, $s->orders()->count());
    }

    public function test_paket_membatasi_penyewa_dan_pembayaran_memperpanjang(): void
    {
        $w = $this->demo();
        $op = $this->as('owner');
        $tenant = Setup::workspace('Penyewa', $u = User::create(['name' => 'Tia', 'email' => 'tia@uji.test', 'password' => 'rahasia123']));
        $this->post('/app/operator/paket', ['name' => 'Kecil', 'price' => 99000, 'unit' => 'month', 'is_active' => 1, 'limits' => ['members' => 1, 'contacts' => 1]])->assertSessionHas('ok');
        $p = Plan::where('name', 'Kecil')->first();
        $this->post('/app/operator/ruang/'.$tenant->id, ['plan_id' => $p->id, 'plan_until' => now()->toDateString(), 'bill' => 1])->assertRedirect(route('subscriptions.index'));
        Tenant::set($w);
        $s = Subscription::where('billed_workspace_id', $tenant->id)->sole();
        $o = Subscriptions::bill($s);
        Orders::markPaid($o);
        $this->assertTrue($tenant->fresh()->plan_until->isAfter(now()->addDays(25)));

        $u->update(['current_workspace_id' => $tenant->id]);
        $this->actingAs($u->fresh());
        $this->get('/app/operator')->assertForbidden();
        $this->post('/app/kontak', ['name' => 'Satu'])->assertSessionHasNoErrors();
        $this->post('/app/kontak', ['name' => 'Dua'])->assertSessionHas('gagal');
        $this->post('/app/anggota', ['name' => 'X', 'email' => 'x@uji.test', 'role_id' => \App\Models\Role::withoutGlobalScope('workspace')->where('workspace_id', $tenant->id)->where('key', 'agent')->value('id')])->assertSessionHas('gagal');
        $tenant->fresh()->update(['plan_until' => now()->subDays(20)]);
        Tenant::set($tenant->fresh());
        $this->assertStringContainsString('habis', Quota::block('broadcast'));
        $this->actingAs($op);
    }
}
