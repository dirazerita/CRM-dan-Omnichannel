<?php

namespace Tests\Feature;

use App\Models\ApiToken;
use App\Models\Contact;
use App\Models\Deal;
use App\Models\Role;
use App\Support\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class TenancyTest extends TestCase
{
    use RefreshDatabase;

    public function test_tanpa_ruang_kerja_tidak_ada_data_yang_terbaca(): void
    {
        $this->shop();
        Contact::create(['name' => 'Sari']);
        Tenant::set(null);
        $this->assertSame(0, Contact::count());
    }

    public function test_bisnis_lain_tidak_bisa_membuka_atau_memakai_data_kita(): void
    {
        $a = $this->shop('Bisnis A');
        $x = Contact::create(['name' => 'Rahasia A']);
        $b = $this->shop('Bisnis B');
        $this->actingAs($this->owner($b));
        $this->get('/app/kontak/'.$x->id)->assertNotFound();
        $this->put('/app/kontak/'.$x->id, ['name' => 'Dibajak'])->assertNotFound();
        $this->delete('/app/kontak/'.$x->id)->assertNotFound();
        $this->post('/app/deal', ['title' => 'Curi', 'contact_id' => $x->id, 'value' => 1])->assertSessionHasErrors('contact_id');
        $this->get('/app/kontak')->assertOk()->assertDontSee('Rahasia A');
        $this->assertSame('Rahasia A', Contact::withoutGlobalScopes()->find($x->id)->name);
        $this->assertSame(0, Deal::withoutGlobalScopes()->count());
    }

    public function test_token_api_hanya_melihat_ruang_kerjanya_dan_token_baca_tidak_bisa_menulis(): void
    {
        $a = $this->shop('Bisnis A');
        Contact::create(['name' => 'Rahasia A']);
        $b = $this->shop('Bisnis B');
        Contact::create(['name' => 'Milik B', 'phone' => '6281200000001']);
        ApiToken::create(['user_id' => $this->owner($b)->id, 'name' => 'baca', 'hint' => 'x', 'token_hash' => hash('sha256', 'crm_baca')]);
        ApiToken::create(['user_id' => $this->owner($b)->id, 'name' => 'tulis', 'hint' => 'x', 'can_write' => true, 'token_hash' => hash('sha256', 'crm_tulis')]);
        Tenant::set(null);
        $this->getJson('/api/v1/contacts')->assertUnauthorized();
        $this->withToken('crm_baca')->getJson('/api/v1/contacts')->assertOk()->assertJsonFragment(['name' => 'Milik B'])->assertJsonMissing(['name' => 'Rahasia A']);
        $this->withToken('crm_baca')->postJson('/api/v1/contacts', ['name' => 'Baru'])->assertForbidden();
        $this->withToken('crm_tulis')->postJson('/api/v1/contacts', ['name' => 'Milik B', 'phone' => '0812-0000-0001', 'city' => 'Surabaya'])->assertOk()->assertJson(['created' => false]);
        $this->withToken('crm_tulis')->postJson('/api/v1/contacts', ['name' => 'Baru', 'phone' => '081200000002'])->assertCreated();
    }

    public function test_admin_tidak_bisa_menaikkan_izinnya_sendiri_menjadi_pemilik(): void
    {
        $w = $this->shop();
        $u = \App\Models\User::create(['name' => 'Admin', 'email' => 'admin@uji.test', 'password' => bcrypt('x')]);
        \App\Services\Setup::member($w, $u, 'admin');
        $owner = Role::where('key', 'owner')->value('id');
        $this->actingAs($u->fresh());
        $this->put('/app/anggota/'.$u->id, ['role_id' => $owner, 'is_active' => 1])->assertForbidden();
        $this->post('/app/anggota/'.$this->owner($w)->id.'/sandi')->assertForbidden();
        $this->assertSame('admin', DB::table('workspace_user')->join('roles', 'roles.id', '=', 'role_id')->where('user_id', $u->id)->value('roles.key'));
    }

    public function test_peran_kustom_tidak_bisa_diberi_izin_yang_tidak_dimiliki_pembuatnya(): void
    {
        $w = $this->shop();
        $r = Role::create(['key' => 'hr', 'name' => 'HR', 'permissions' => ['team.manage']]);
        $u = \App\Models\User::create(['name' => 'HR', 'email' => 'hr@uji.test', 'password' => bcrypt('x')]);
        \App\Services\Setup::member($w, $u, 'hr');
        $this->actingAs($u->fresh())->post('/app/peran', ['name' => 'Super', 'permissions' => ['settings.manage']])->assertForbidden();
    }

    public function test_nomor_disamarkan_untuk_peran_tanpa_izin(): void
    {
        $w = $this->shop();
        $c = Contact::create(['name' => 'Sari', 'phone' => '6281234567890', 'email' => 'sari@contoh.test']);
        $u = \App\Models\User::create(['name' => 'Tamu', 'email' => 'tamu@uji.test', 'password' => bcrypt('x')]);
        \App\Services\Setup::member($w, $u, 'viewer');
        $this->actingAs($u->fresh())->get('/app/kontak/'.$c->id)->assertOk()->assertDontSee('81234567890')->assertDontSee('1234-5678')->assertDontSee('sari@contoh.test');
    }

    public function test_masuk_dikunci_setelah_banyak_salah(): void
    {
        $w = $this->shop();
        for ($i = 0; $i < 12; $i++) {
            $res = $this->post('/masuk', ['email' => $this->owner($w)->email, 'password' => 'salah']);
        }
        $this->assertGuest();
        $this->assertContains($res->getStatusCode(), [302, 429]);
        $this->post('/masuk', ['email' => $this->owner($w)->email, 'password' => 'rahasia123']);
        $this->assertGuest();
    }
}
