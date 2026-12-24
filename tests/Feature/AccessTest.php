<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\User;
use App\Models\Workspace;
use App\Services\DataQuery;
use App\Support\Oidc;
use App\Support\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** SSO perusahaan, tanya data, dan pemindai kartu nama. */
class AccessTest extends TestCase
{
    use RefreshDatabase;

    private function sso(Workspace $w, array $set = []): array
    {
        $w->putSettings($set + ['sso.on' => true, 'sso.issuer' => 'https://idp.uji', 'sso.client_id' => 'cid', 'sso.domains' => 'kopi.co.id', 'sso.auto' => true, 'sso.role' => 'agent']);
        $w->putSecrets(['sso.client_secret' => 'rahasia']);
        $key = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
        $rsa = openssl_pkey_get_details($key)['rsa'];

        return [$key, ['kty' => 'RSA', 'kid' => 'k1', 'n' => Oidc::b64($rsa['n']), 'e' => Oidc::b64($rsa['e'])]];
    }

    private function login($key, array $jwk, array $claims, array $head = [], bool $flip = false)
    {
        Http::swap(new \Illuminate\Http\Client\Factory);
        Http::preventStrayRequests();
        $token = '';
        Http::fake(['idp.uji/.well-known/*' => Http::response(['issuer' => 'https://idp.uji', 'authorization_endpoint' => 'https://idp.uji/auth', 'token_endpoint' => 'https://idp.uji/token', 'jwks_uri' => 'https://idp.uji/keys']), 'idp.uji/keys' => Http::response(['keys' => [$jwk]]), 'idp.uji/token' => function () use (&$token) {
            return Http::response(['id_token' => $token]);
        }]);
        parse_str(parse_url($this->get('/masuk/sso/'.Workspace::first()->slug)->assertRedirect()->headers->get('Location'), PHP_URL_QUERY), $q);
        $b = Oidc::b64(json_encode($head + ['alg' => 'RS256', 'kid' => 'k1'])).'.'.Oidc::b64(json_encode($claims + ['iss' => 'https://idp.uji', 'aud' => 'cid', 'exp' => time() + 300, 'nonce' => $q['nonce'], 'email_verified' => true]));
        openssl_sign($b, $sig, $key, OPENSSL_ALGO_SHA256);
        $token = $b.'.'.Oidc::b64($flip ? strrev($sig) : $sig);

        return $this->get('/masuk/sso/balik?code=x&state='.$q['state']);
    }

    public function test_sso_memeriksa_token_dan_membuat_akun_dari_domain_terdaftar(): void
    {
        $w = $this->demo();
        [$key, $jwk] = $this->sso($w);
        $new = ['email' => 'baru@kopi.co.id', 'name' => 'Orang Baru'];
        foreach ([[$new, [], true], [['iss' => 'https://lain.uji'] + $new], [['aud' => 'orang-lain'] + $new], [['exp' => time() - 900] + $new], [['nonce' => 'tebakan'] + $new], [$new, ['alg' => 'none']], [['email' => 'x@gmail.com']], [['email_verified' => false] + $new]] as $bad) {
            $this->login($key, $jwk, ...$bad)->assertRedirect('/masuk')->assertSessionHas('gagal');
            $this->assertGuest();
        }
        $this->login($key, $jwk, $new)->assertRedirect('/app');
        $u = User::where('email', 'baru@kopi.co.id')->first();
        $this->assertAuthenticatedAs($u);
        $this->assertSame('agent', $u->membership($w->id)->role_key);
    }

    public function test_sesi_sso_terkurung_di_bisnisnya(): void
    {
        $w = $this->demo();
        [$key, $jwk] = $this->sso($w, ['sso.domains' => 'demo.test', 'sso.only' => true]);
        $owner = User::where('email', 'owner@demo.test')->first();
        $lain = \App\Services\Setup::workspace('Lain', $owner);
        $this->login($key, $jwk, ['email' => 'owner@demo.test'])->assertRedirect('/app');
        $this->get('/app')->assertOk();
        $this->post('/app/ruang/'.$lain->id.'/pindah')->assertForbidden();
        $this->get('/app/operator')->assertForbidden();
        $this->post('/app/profil', ['name' => 'X', 'email' => 'rebut@uji.test'])->assertForbidden();
        $owner->update(['current_workspace_id' => $lain->id]);
        $this->actingAs($owner->fresh());
        $this->get('/app')->assertOk();
        $this->assertSame($w->id, $owner->fresh()->current_workspace_id);
        // Wajib SSO: petugas dengan kata sandi ditolak, pemilik tetap bisa masuk.
        $this->flushSession();
        $this->as('cs');
        $this->get('/app')->assertForbidden()->assertSee('mewajibkan SSO');
        $this->as('owner');
        $this->get('/app')->assertOk();
    }

    public function test_tanya_data_tanpa_ai_menghitung_dari_data_asli(): void
    {
        $w = $this->demo();
        $this->as('owner');
        Tenant::set($w);
        $sum = Order::where('payment_status', 'paid')->where('paid_at', '>=', now(tz())->startOfMonth()->utc())->sum('total');
        $x = DataQuery::ask('Berapa omzet bulan ini?')['answer'];
        $this->assertEqualsWithDelta($sum, $x['total'], 0.01);
        $this->assertStringContainsString(rupiah(round($sum)), $x['text']);
        foreach (['Kanal mana paling ramai minggu ini?' => ['conversations', 'count', 'channel_id', 'week'], 'Penjualan per hari 14 hari terakhir' => ['sales', 'sum:total', 'day', '14d'], 'Kenapa deal kalah tahun ini' => ['lost', 'count', 'lost_reason', 'year'], 'siapa yang closing paling banyak bulan lalu' => ['won', 'count', 'owner_id', 'last_month'], 'rata-rata respons kemarin' => ['conversations', 'avg:first_response_seconds', 'none', 'yesterday']] as $q => $want) {
            $s = DataQuery::parse($q);
            $this->assertSame($want, [$s['source'], $s['metric'], $s['group'], $s['period']], $q);
            $this->assertNotNull(DataQuery::run($s));
        }
        $day = DataQuery::run(['source' => 'sales', 'metric' => 'sum:total', 'group' => 'day', 'period' => '30d']);
        $this->assertCount(30, $day['rows']);
        $this->assertEqualsWithDelta($day['total'], array_sum(array_column($day['rows'], 'value')), 1);
        $this->assertNull(DataQuery::ask('Siapa presiden Prancis?')['answer']);
        // Permintaan di luar daftar tidak pernah sampai ke kueri.
        $this->assertNull(DataQuery::run(['source' => 'users', 'metric' => 'count']));
        $this->assertNull(DataQuery::run(['source' => 'sales', 'metric' => 'sum:password']));
        $this->get('/app/laporan/tanya?q=omzet+bulan+ini')->assertOk()->assertSee('Penjualan lunas');
        $this->as('cs');
        $this->get('/app/laporan/tanya')->assertForbidden();
    }

    public function test_tanya_data_dan_kartu_nama_dengan_ai(): void
    {
        config(['app.skip_dns_check' => true]);
        $w = $this->demo();
        $w->putSettings(['ai.provider' => 'compatible', 'ai.base_url' => 'https://ai.uji/v1', 'ai.model' => 'm']);
        $w->putSecrets(['ai.key' => 'k']);
        $reply = fn (array $j) => Http::response(['choices' => [['message' => ['content' => json_encode($j)], 'finish_reason' => 'stop']], 'usage' => ['prompt_tokens' => 1, 'completion_tokens' => 1]]);
        $spec = ['can' => true, 'source' => 'deals', 'metric' => 'sum:value', 'group' => 'status', 'period' => 'year', 'from' => '', 'to' => '', 'filter_by' => 'owner_id', 'filter_value' => 'bagus', 'compare' => false];
        Http::fake(['ai.uji/*' => Http::sequence()->pushResponse($reply($spec))->pushResponse($reply(['name' => 'Rani Putri', 'job_title' => 'Manajer', 'company_name' => 'Hotel Asri', 'phone' => '0812 3456 7890', 'email' => 'rani@asri.co.id', 'address' => '', 'city' => 'Solo']))]);
        $this->as('owner');
        Tenant::set($w->fresh());
        $x = DataQuery::ask('nilai deal bagus tahun ini');
        $this->assertSame('ai', $x['how']);
        $own = User::where('name', 'like', 'Bagus%')->value('id');
        $this->assertEqualsWithDelta(\App\Models\Deal::where('owner_id', $own)->where('created_at', '>=', now(tz())->startOfYear()->utc())->sum('value'), $x['answer']['total'], 1);
        $this->post('/app/kontak/kartu-nama', ['photo' => UploadedFile::fake()->image('kartu.jpg', 600, 350)], ['Accept' => 'application/json'])->assertOk()->assertJson(['name' => 'Rani Putri', 'city' => 'Solo']);
    }
}
