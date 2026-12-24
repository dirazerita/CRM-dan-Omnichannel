<?php

namespace Tests\Feature;

use App\Models\ApiToken;
use App\Models\Contact;
use App\Models\Conversation;
use App\Models\Deal;
use App\Models\Task;
use App\Models\User;
use App\Support\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Kontrak data yang dipakai aplikasi Android dan iOS. */
class MobileTest extends TestCase
{
    use RefreshDatabase;

    private function login(string $who = 'owner'): array
    {
        return $this->postJson('/api/v1/app/masuk', ['email' => $who.'@demo.test', 'password' => 'demo12345', 'device' => 'Pixel Uji'])->assertOk()->json();
    }

    public function test_masuk_dan_semua_layar_utama_terisi(): void
    {
        $w = $this->demo();
        $this->postJson('/api/v1/app/masuk', ['email' => 'owner@demo.test', 'password' => 'salah', 'device' => 'x'])->assertStatus(422)->assertJsonPath('message', 'Email atau kata sandi salah.');
        $s = $this->login();
        $h = ['Authorization' => 'Bearer '.$s['token']];
        $this->assertTrue($s['workspace']['demo']);
        $get = fn ($u) => $this->getJson('/api/v1/app/'.$u, $h)->assertOk();
        $get('beranda')->assertJsonStructure(['user' => ['name', 'status'], 'cards' => [['key', 'label', 'value']], 'tasks', 'unread']);
        $get('kabar')->assertJsonStructure(['now', 'last', 'items', 'chats']);
        $id = $get('inbox?view=open')->assertJsonStructure(['items' => [['id', 'name', 'preview', 'at', 'unread', 'type', 'demo']], 'more', 'counts'])->json('items.0.id');
        $get('inbox/'.$id)->assertJsonStructure(['messages' => [['id', 'dir', 'text', 'at', 'day', 'files', 'sim']], 'c' => ['status', 'name', 'can']]);
        $this->postJson("/api/v1/app/inbox/{$id}/pesan", ['mode' => 'reply', 'body' => 'Halo dari HP'], $h)->assertOk()->assertJsonPath('messages.0.text', 'Halo dari HP');
        $this->postJson("/api/v1/app/inbox/{$id}/aksi", ['type' => 'assign', 'value' => $s['user']['id']], $h)->assertOk();
        Tenant::set($w);
        $this->assertSame($s['user']['id'], Conversation::find($id)->assignee_id);
        $k = $get('kontak?q=sari')->json('items.0.id');
        $get('kontak/'.$k)->assertJsonStructure(['name', 'dial', 'facts', 'chats', 'deals', 'history']);
        $deal = $get('deal')->assertJsonStructure(['stages' => [['id', 'name', 'total', 'deals']]])->json('stages');
        $from = collect($deal)->first(fn ($x) => $x['deals']);
        $to = collect($deal)->last(fn ($x) => $x['id'] !== $from['id']);
        $this->postJson('/api/v1/app/deal/'.$from['deals'][0]['id'], ['stage_id' => $to['id']], $h)->assertOk();
        $get('telepon')->assertJsonStructure(['items' => [['name', 'in', 'status', 'at']], 'mode']);
        $get('kunjungan')->assertJsonStructure(['open', 'planned', 'done']);
        $this->postJson('/api/v1/app/tugas', ['title' => 'Kirim contoh'], $h)->assertOk();
        Tenant::set($w);
        $t = Task::where('title', 'Kirim contoh')->firstOrFail();
        $this->postJson("/api/v1/app/tugas/{$t->id}/selesai", [], $h)->assertOk();
        $this->assertNotNull($t->fresh()->done_at);
        $this->postJson('/api/v1/app/kontak', ['name' => 'Baru', 'phone' => '081299998888'], $h)->assertOk();
        $this->postJson('/api/v1/app/kontak', ['name' => 'Ganda', 'phone' => '+6281299998888'], $h)->assertStatus(422);
        $this->postJson('/api/v1/app/keluar', [], $h)->assertOk();
        $this->getJson('/api/v1/app/beranda', $h)->assertUnauthorized();
    }

    public function test_izin_dan_ruang_kerja_tetap_dijaga_di_hp(): void
    {
        $w = $this->demo();
        $h = ['Authorization' => 'Bearer '.$this->login('sales')['token']];
        $lain = $this->shop('Lain');
        $asing = Contact::create(['name' => 'Rahasia']);
        $this->getJson('/api/v1/app/kontak/'.$asing->id, $h)->assertNotFound();
        $this->postJson('/api/v1/app/ruang/'.$lain->id, [], $h)->assertNotFound();
        Tenant::set($w);
        $milik = Deal::where('owner_id', User::where('email', 'owner@demo.test')->value('id'))->value('id') ?? Deal::create(['title' => 'x', 'pipeline_id' => \App\Models\Pipeline::value('id'), 'stage_id' => \App\Models\Stage::value('id'), 'owner_id' => User::where('email', 'owner@demo.test')->value('id')])->id;
        $this->postJson('/api/v1/app/deal/'.$milik, ['status' => 'won'], $h)->assertNotFound();
        $w->putSettings(['security.ip_allow' => '10.9.9.9']);
        $this->getJson('/api/v1/app/beranda', $h)->assertForbidden();
    }

    public function test_kode_dua_langkah_dan_ganti_ruang_kerja(): void
    {
        $w = $this->demo();
        $u = User::where('email', 'owner@demo.test')->first();
        $b = \App\Services\Setup::workspace('Cabang', $u);
        $s = $this->login();
        $n = $this->postJson('/api/v1/app/ruang/'.$b->id, [], ['Authorization' => 'Bearer '.$s['token']])->assertOk()->assertJsonPath('workspace.name', 'Cabang')->json();
        $this->assertSame(1, ApiToken::withoutGlobalScopes()->count());
        $this->getJson('/api/v1/app/beranda', ['Authorization' => 'Bearer '.$n['token']])->assertOk();
        $u->forceFill(['two_factor_secret' => 'JBSWY3DPEHPK3PXP', 'two_factor_enabled_at' => now()])->save();
        $this->postJson('/api/v1/app/masuk', ['email' => 'owner@demo.test', 'password' => 'demo12345', 'device' => 'x'])->assertStatus(428)->assertJsonPath('need_code', true);
        $this->postJson('/api/v1/app/masuk', ['email' => 'owner@demo.test', 'password' => 'demo12345', 'device' => 'x', 'code' => '000000'])->assertStatus(422);
    }
}
