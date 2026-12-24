<?php

namespace Tests\Feature;

use App\Models\ApiToken;
use App\Models\Call;
use App\Models\CallLeg;
use App\Models\CallQueue;
use App\Models\User;
use App\Services\AppPush;
use App\Services\Notifier;
use App\Support\Oidc;
use App\Support\Tenant;
use App\Voice\Switchboard;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** Notifikasi seketika, kode sambung, dan layar telepon di aplikasi HP. */
class AppPhoneTest extends TestCase
{
    use RefreshDatabase;

    private function keys(): array
    {
        openssl_pkey_export(openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]), $rsa);
        $ec = openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_EC, 'curve_name' => 'prime256v1']);
        openssl_pkey_export($ec, $p8);

        return [$rsa, $p8, openssl_pkey_get_details($ec)['key']];
    }

    private function app(string $project = 'crm-uji'): string
    {
        return json_encode(['project_info' => ['project_id' => $project, 'project_number' => '123'], 'client' => [['client_info' => ['mobilesdk_app_id' => '1:9:android:lain', 'android_client_info' => ['package_name' => 'com.lain']], 'api_key' => [['current_key' => 'AIzaLain']]], ['client_info' => ['mobilesdk_app_id' => '1:123:android:abc', 'android_client_info' => ['package_name' => 'id.vibetool.crm']], 'api_key' => [['current_key' => 'AIzaUji']]]]]);
    }

    private function setKeys(): string
    {
        Storage::fake('local');
        Cache::flush();
        [$rsa, $p8, $pub] = $this->keys();
        AppPush::save(['app' => AppPush::readApp($this->app()), 'fcm' => ['email' => 'svc@crm-uji.test', 'key' => $rsa, 'project_id' => 'crm-uji'], 'apns' => ['key' => $p8, 'key_id' => 'KID', 'team_id' => 'TEAM', 'bundle' => 'id.vibetool.crm']]);
        Http::fake(['oauth2.googleapis.com/*' => Http::response(['access_token' => 'akses', 'expires_in' => 3600]), 'fcm.googleapis.com/*' => fn ($r) => $r['message']['token'] === 'hilang' ? Http::response(['error' => ['status' => 'NOT_FOUND', 'details' => [['errorCode' => 'UNREGISTERED']]]], 404) : Http::response(['name' => 'ok']), '*push.apple.com/*' => Http::response('', 200), 'api.twilio.com/*' => Http::response(['sid' => 'CA9'])]);

        return $pub;
    }

    private function login(string $who): array
    {
        return ['Authorization' => 'Bearer '.$this->postJson('/api/v1/app/masuk', ['email' => $who.'@demo.test', 'password' => 'demo12345', 'device' => 'Pixel'])->assertOk()->json('token')];
    }

    public function test_pemilik_server_memasang_kunci_dan_hp_menerima_kabar(): void
    {
        $w = $this->demo();
        $this->as('cs');
        $this->post('/app/operator/notifikasi')->assertForbidden();
        $this->as('owner');
        Storage::fake('local');
        [$rsa, $p8] = $this->keys();
        $f = fn ($n, $s) => UploadedFile::fake()->createWithContent($n, $s);
        $svc = fn ($p) => json_encode(['type' => 'service_account', 'project_id' => $p, 'client_email' => 'svc@x.test', 'private_key' => $rsa]);
        $this->post('/app/operator/notifikasi', ['fcm_app' => $f('a.json', '{}')])->assertSessionHas('gagal');
        $this->post('/app/operator/notifikasi', ['fcm_app' => $f('a.json', $this->app()), 'fcm_server' => $f('b.json', $svc('proyek-lain'))])->assertSessionHas('gagal');
        $this->post('/app/operator/notifikasi', ['fcm_app' => $f('a.json', $this->app()), 'fcm_server' => $f('b.json', $svc('crm-uji')), 'apns_key' => $f('k.p8', $p8), 'apns_key_id' => 'KID', 'apns_team' => 'TEAM', 'apns_bundle' => 'id.vibetool.crm'])->assertSessionHas('ok');
        $this->assertStringNotContainsString('PRIVATE', Storage::disk('local')->get('push.enc'));
        $this->get('/app/operator')->assertOk()->assertSee('Terpasang: crm-uji')->assertDontSee('PRIVATE KEY');

        $pub = $this->setKeys();
        $h = $this->login('cs');
        $this->getJson('/api/v1/app/push', $h)->assertOk()->assertJson(['fcm' => ['app_id' => '1:123:android:abc', 'api_key' => 'AIzaUji'], 'apns' => true])->assertDontSee('PRIVATE');
        $this->postJson('/api/v1/app/push', ['platform' => 'android', 'token' => 'hp:1'], $h)->assertOk()->assertJson(['active' => true]);
        $i = $this->login('cs');
        $this->postJson('/api/v1/app/push', ['platform' => 'ios', 'token' => 'abc123', 'env' => 'sandbox'], $i)->assertOk();
        Tenant::set($w);
        $cs = User::where('email', 'cs@demo.test')->first();
        Notifier::push([$cs->id], 'Sari', 'Halo', url('/app/inbox?c=7'));
        Http::assertSent(fn ($r) => str_contains($r->url(), '/projects/crm-uji/messages:send') && $r->hasHeader('Authorization', 'Bearer akses') && $r['message']['data'] === ['kind' => 'kabar', 'title' => 'Sari', 'body' => 'Halo', 'chat' => '7'] && $r['message']['android']['priority'] === 'HIGH');
        Http::assertSent(function ($r) use ($pub) {
            if (! str_starts_with($r->url(), 'https://api.sandbox.push.apple.com/3/device/abc123')) {
                return false;
            }
            [$a, $b, $sig] = explode('.', substr($r->header('Authorization')[0], 7));
            $raw = base64_decode(strtr($sig, '-_', '+/'));
            // Kembalikan ke bentuk DER lalu periksa dengan kunci publik.
            $int = fn ($x) => "\x02".chr(strlen($x = (ord(($x = ltrim($x, "\0"))[0]) > 127 ? "\0" : '').$x)).$x;
            $der = $int(substr($raw, 0, 32)).$int(substr($raw, 32));

            return strlen($raw) === 64 && openssl_verify("$a.$b", "\x30".chr(strlen($der)).$der, $pub, OPENSSL_ALGO_SHA256) === 1 && $r->hasHeader('apns-topic', 'id.vibetool.crm') && $r['aps']['alert']['title'] === 'Sari' && $r['chat'] === '7';
        });
        // Aplikasi yang sudah dihapus tidak dikirimi lagi, dan keluar mencabut pendaftaran.
        ApiToken::where('push_token', 'hp:1')->update(['push_token' => 'hilang']);
        Notifier::push([$cs->id], 'A', 'B', null);
        $this->assertSame(0, ApiToken::where('push_token', 'hilang')->count());
        $this->postJson('/api/v1/app/keluar', [], $i)->assertOk();
        Tenant::set($w);
        $this->assertFalse(AppPush::reachable($cs->id));
    }

    public function test_kode_sambung_sekali_pakai_dan_wajib_sso(): void
    {
        $w = $this->demo();
        $w->putSettings(['sso.on' => true, 'sso.only' => true]);
        $this->postJson('/api/v1/app/masuk', ['email' => 'cs@demo.test', 'password' => 'demo12345', 'device' => 'x'])->assertStatus(422)->assertSee('mewajibkan SSO');
        $this->as('cs');
        $d = $this->withSession(['sso_ws' => $w->id])->postJson('/app/sambung-hp')->assertOk()->json();
        $this->assertStringStartsWith('crmomni://sambung?s=', $d['link']);
        $this->postJson('/api/v1/app/masuk-kode', ['code' => 'AAAAA-AAAAA', 'device' => 'x'])->assertStatus(422);
        $t = $this->postJson('/api/v1/app/masuk-kode', ['code' => strtolower($d['code']), 'device' => 'x'])->assertOk()->json('token');
        $this->postJson('/api/v1/app/masuk-kode', ['code' => $d['code'], 'device' => 'x'])->assertStatus(422);
        $this->getJson('/api/v1/app/beranda', $h = ['Authorization' => 'Bearer '.$t])->assertOk();
        // Token dari SSO tidak bisa berpindah ke bisnis lain milik orang yang sama.
        $lain = \App\Services\Setup::workspace('Lain', User::where('email', 'cs@demo.test')->first());
        $this->postJson('/api/v1/app/ruang/'.$lain->id, [], $h)->assertStatus(422);
    }

    public function test_telepon_berdering_di_aplikasi_dan_diangkat_di_layarnya(): void
    {
        $w = $this->demo();
        $this->setKeys();
        $h = $this->login('cs');
        $this->postJson('/api/v1/app/telepon/mode', ['mode' => 'app'], $h)->assertStatus(422);
        $this->postJson('/api/v1/app/push', ['platform' => 'android', 'token' => 'hp:1'], $h)->assertOk();
        $this->postJson('/api/v1/app/telepon/mode', ['mode' => 'app'], $h)->assertOk();
        Tenant::set($w);
        Call::whereIn('status', Call::LIVE)->update(['status' => 'completed']);
        DB::table('workspace_user')->where('user_id', '!=', $cs = User::where('email', 'cs@demo.test')->value('id'))->update(['phone_mode' => 'off']);
        $w->putSecrets(['voice.sid' => 'AC1', 'voice.token' => 't', 'voice.key_sid' => 'SK1', 'voice.key_secret' => 's']);
        $w->putSettings(['voice.from' => '+6221']);
        $q = CallQueue::create(['name' => 'Uji', 'strategy' => 'longest', 'ring_seconds' => 20, 'max_wait' => 60, 'overflow' => 'hangup', 'is_active' => true]);
        $c = Call::create(['direction' => 'in', 'provider' => 'twilio', 'kind' => 'phone', 'phone' => '628123', 'status' => 'new', 'external_id' => 'CA1']);
        Switchboard::enqueue($c, $q);
        $leg = CallLeg::where('call_id', $c->id)->sole();
        $this->assertSame(['app', $cs, null], [$leg->via, $leg->user_id, $leg->external_id]);
        Http::assertSent(fn ($r) => str_contains($r->url(), 'fcm') && ($r['message']['data']['kind'] ?? '') === 'telepon' && $r['message']['data']['leg'] === (string) $leg->id && $r['message']['android']['ttl'] === '30s');
        Http::assertNotSent(fn ($r) => str_contains($r->url(), 'twilio'));

        // Layar telepon dibuka dengan tautan sekali pakai, dan sesinya tidak bisa membuka bagian lain.
        $url = $this->postJson('/api/v1/app/telepon/layar', [], $h)->assertOk()->json('url');
        auth()->forgetGuards();
        $this->get($url.'?angkat='.$leg->id)->assertRedirect('/app/telepon/aplikasi?angkat='.$leg->id);
        $this->get('/app/telepon/aplikasi?angkat='.$leg->id)->assertOk()->assertSee('Dibuat Oleh : Harindra Darmawan. Powered By')->assertSee('Di aplikasi');
        $this->get('/app/inbox')->assertForbidden();
        $this->get('/app/kontak')->assertForbidden();
        $this->postJson('/app/telepon/siap')->assertOk()->assertJson(['n' => 1]);
        $this->postJson('/app/telepon/siap')->assertOk()->assertJson(['n' => 0]);
        Http::assertSent(fn ($r) => str_contains($r->url(), 'twilio.com') && str_starts_with($r['To'], 'client:w'.$w->id.'u'.$cs));
        $this->getJson('/app/telepon/keadaan')->assertOk()->assertJsonPath('ringing.0.via', 'browser');
        auth()->forgetGuards();
        $this->flushSession();
        $this->get($url)->assertStatus(410);

        // Penelepon menutup sebelum diangkat: dering di HP dihentikan.
        Tenant::set($w);
        Switchboard::finish($c->fresh());
        Http::assertSent(fn ($r) => str_contains($r->url(), 'fcm') && ($r['message']['data']['kind'] ?? '') === 'telepon-selesai');
    }

    /** Laravel membagikan variabel \$app ke semua tampilan, jadi penanda layar HP tidak boleh memakai nama itu. */
    public function test_web_biasa_tidak_tertutup_layar_telepon_hp(): void
    {
        $this->demo();
        $this->as('owner');
        $this->get('/app')->assertOk()->assertSee('Di browser')->assertDontSee('inset-0 overflow-y-auto pb-10', false);
    }
}
