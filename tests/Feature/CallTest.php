<?php

namespace Tests\Feature;

use App\Models\Call;
use App\Models\CallLeg;
use App\Models\CallMenu;
use App\Models\CallNumber;
use App\Models\CallQueue;
use App\Models\Contact;
use App\Models\ContactIdentity;
use App\Models\Dialer;
use App\Models\Task;
use App\Models\User;
use App\Omni\Drivers\Twilio;
use App\Services\Scheduler;
use App\Support\Tenant;
use App\Voice\Switchboard;
use App\Voice\TwilioGateway;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class CallTest extends TestCase
{
    use RefreshDatabase;

    private $w;

    private User $a;

    private User $b;

    private int $n = 0;

    private function office(): void
    {
        $this->w = $this->shop();
        $this->w->putSettings(['voice.from' => '+62215550000', 'voice.wrap_seconds' => 0]);
        $this->w->putSecrets(['voice.sid' => 'AC1', 'voice.token' => 'rahasia', 'voice.key_sid' => 'SK1', 'voice.key_secret' => 'kunci']);
        Tenant::set($this->w->fresh());
        $this->a = $this->owner($this->w);
        $this->b = User::create(['name' => 'Budi', 'email' => 'budi@uji.test', 'password' => bcrypt('x'), 'phone' => '081200000002', 'current_workspace_id' => $this->w->id]);
        $this->w->users()->attach($this->b->id, ['role_id' => \App\Models\Role::where('key', 'agent')->value('id')]);
        Http::fake(function ($r) {
            if (str_contains($r->url(), 'api.twilio.com')) {
                return Http::response(['sid' => 'CA'.(++$this->n)], 201);
            }
            if (str_contains($r->url(), '/calls')) {
                return Http::response(['messaging_product' => 'whatsapp', 'calls' => [['id' => 'wacid.out']]]);
            }

            return Http::response(['messages' => [['id' => 'wamid.'.(++$this->n)]]]);
        });
    }

    private function online(User $u, string $mode = 'browser'): void
    {
        DB::table('workspace_user')->where('workspace_id', $this->w->id)->where('user_id', $u->id)->update(['phone_mode' => $mode, 'phone_seen_at' => now()]);
    }

    /** Kirim webhook bertanda tangan seperti Twilio. */
    private function twilio(string $path, array $data = [], ?string $token = 'rahasia')
    {
        $url = str_starts_with($path, 'http') ? $path : url('webhook/suara/'.$this->w->slug.'/'.$path);
        $r = $this->post($url, $data, ['X-Twilio-Signature' => Twilio::signature($url, $data, $token)]);
        Tenant::set($this->w->fresh());

        return $r;
    }

    private function attr(string $xml, string $name): string
    {
        preg_match('/ '.$name.'="([^"]*)"/', $xml, $m);

        return html_entity_decode($m[1] ?? '');
    }

    public function test_telepon_masuk_melewati_menu_lalu_diangkat_petugas(): void
    {
        $this->office();
        $q = CallQueue::create(['name' => 'Penjualan', 'strategy' => 'all']);
        $m = CallMenu::create(['name' => 'Utama', 'greeting' => 'Tekan 1', 'options' => [['digit' => '1', 'label' => 'Penjualan', 'target' => 'queue:'.$q->id]]]);
        CallNumber::create(['number' => '+62215550000', 'entry' => 'menu:'.$m->id]);
        $this->online($this->a);
        $this->online($this->b, 'hp');

        $this->twilio('masuk', ['From' => '+628123456789', 'To' => '+62215550000', 'CallSid' => 'CAx'], 'salah')->assertForbidden();
        $x = $this->twilio('masuk', ['From' => '+628123456789', 'To' => '+62215550000', 'CallSid' => 'CAx'])->assertOk()->assertSee('Tekan 1')->getContent();
        $x = $this->twilio($this->attr($x, 'action'), ['Digits' => '1'])->assertOk()->assertSee('<Conference', false)->getContent();

        $c = Call::firstOrFail();
        $this->assertSame('queued', $c->status);
        $this->assertSame('628123456789', $c->contact->phone);
        $this->assertCount(2, $legs = $c->legs()->orderBy('id')->get());
        Http::assertSent(fn ($r) => str_starts_with((string) $r['To'], 'client:w'.$this->w->id.'u'.$this->a->id));
        Http::assertSent(fn ($r) => $r['To'] === '+6281200000002');

        // Petugas di HP menekan 1, petugas di browser terlambat.
        $hp = $legs->firstWhere('user_id', $this->b->id);
        $x = $this->twilio("jawab/{$c->uuid}/{$hp->id}")->assertSee('Tekan satu')->getContent();
        $this->twilio($this->attr($x, 'action'), ['Digits' => '1'])->assertSee('startConferenceOnEnter="true"', false);
        $this->twilio("jawab/{$c->uuid}/".$legs->firstWhere('user_id', $this->a->id)->id)->assertSee('sudah diterima petugas lain');
        $c->refresh();
        $this->assertSame(['active', $this->b->id], [$c->status, $c->user_id]);

        $this->travel(90)->seconds();
        $this->twilio("status/{$c->uuid}", ['CallStatus' => 'completed']);
        $c->refresh();
        $this->assertSame('completed', $c->status);
        $this->assertEqualsWithDelta(90, $c->duration, 2);
        $this->assertSame(0, CallLeg::whereIn('status', ['ringing', 'joined'])->count());
        // Kabar penutup yang datang dua kali tidak menghitung ulang.
        $this->travel(60)->seconds();
        $this->twilio("status/{$c->uuid}", ['CallStatus' => 'completed']);
        $this->assertEqualsWithDelta(90, $c->fresh()->duration, 2);
    }

    public function test_antrean_tanpa_petugas_masuk_pesan_suara_dan_membuat_tugas(): void
    {
        $this->office();
        $q = CallQueue::create(['name' => 'CS', 'max_wait' => 60]);
        $this->twilio('masuk', ['From' => '+628123456789', 'To' => 'x', 'CallSid' => 'CAy'])->assertSee('<Conference', false);
        $c = Call::firstOrFail();
        $this->twilio("tunggu/{$c->uuid}")->assertSee('Mohon tunggu')->assertSee('tunggu.wav');
        $this->travel(61)->seconds();
        Scheduler::minute();
        $this->assertSame('voicemail', $c->fresh()->status);
        Http::assertSent(fn ($r) => str_ends_with($r->url(), '/Calls/CAy.json') && str_contains((string) $r['Url'], '/pesan/'));
        $this->twilio("status/{$c->uuid}?tutup=1", ['DialCallStatus' => 'completed']);
        $this->assertSame('voicemail', $c->fresh()->status);
        $x = $this->twilio("pesan/{$c->uuid}")->assertSee('<Record', false)->getContent();
        $this->twilio($this->attr($x, 'action'), ['RecordingUrl' => 'https://api.twilio.com/2010-04-01/Accounts/AC1/Recordings/RE1', 'RecordingDuration' => '7']);
        $c->refresh();
        $this->assertSame('no-answer', $c->status);
        $this->assertNotNull($c->voicemail_url);
        $this->assertTrue(Task::where('title', 'like', 'Telepon balik%')->exists());
        $this->actingAs($this->a)->get(route('calls.show', $c))->assertOk()->assertSee('Pesan suara');
    }

    public function test_dering_berpindah_ke_petugas_berikutnya(): void
    {
        $this->office();
        CallQueue::create(['name' => 'CS', 'ring_seconds' => 15]);
        $this->online($this->a);
        $this->online($this->b);
        $this->twilio('masuk', ['From' => '+628123456789', 'To' => 'x', 'CallSid' => 'CAz']);
        $c = Call::firstOrFail();
        $first = $c->legs()->firstOrFail();
        $this->travel(16)->seconds();
        $this->online($this->a);
        $this->online($this->b);
        Switchboard::tick($c);
        $this->assertSame('missed', $first->fresh()->status);
        $this->assertNotSame($first->user_id, $c->legs()->where('status', 'ringing')->value('user_id'));
    }

    public function test_telepon_keluar_alih_dan_pantau(): void
    {
        $this->office();
        $k = Contact::create(['name' => 'Sari', 'phone' => '08123456789']);
        $this->online($this->a);
        $this->online($this->b);
        $this->actingAs($this->a)->postJson('/app/telepon/panggil', ['contact_id' => $k->id])->assertOk()->assertJsonPath('status', 'ringing');
        Tenant::set($this->w);
        $c = Call::firstOrFail();
        $leg = $c->legs()->firstOrFail();
        $this->twilio("jawab/{$c->uuid}/{$leg->id}")->assertSee('dering');
        Http::assertSent(fn ($r) => ($r['To'] ?? '') === '+628123456789');
        $this->twilio("pelanggan/{$c->uuid}")->assertSee('endConferenceOnExit="true"', false);
        $this->twilio("ruang/{$c->uuid}", ['ConferenceSid' => 'CF1', 'StatusCallbackEvent' => 'conference-start']);
        $this->assertSame('active', $c->fresh()->status);

        $this->actingAs($this->a)->postJson('/app/telepon/tahan', ['on' => true])->assertOk();
        Http::assertSent(fn ($r) => str_contains($r->url(), '/Conferences/CF1/Participants/') && $r['Hold'] === 'true');

        // Agen biasa tidak boleh memantau.
        $this->actingAs($this->b)->postJson('/app/telepon/pantau/'.$c->uuid, ['mode' => 'listen'])->assertForbidden();

        $this->actingAs($this->a)->postJson('/app/telepon/alihkan', ['target' => 'user:'.$this->b->id, 'warm' => true])->assertOk();
        Tenant::set($this->w);
        $to = $c->legs()->where('user_id', $this->b->id)->firstOrFail();
        $this->twilio("jawab/{$c->uuid}/{$to->id}")->assertSee('<Conference', false);
        $this->actingAs($this->a)->postJson('/app/telepon/tutup')->assertOk();
        Tenant::set($this->w);
        $c->refresh();
        $this->assertSame(['active', $this->b->id], [$c->status, $c->user_id]);

        $this->actingAs($this->a)->postJson('/app/telepon/pantau/'.$c->uuid, ['mode' => 'whisper'])->assertOk();
        Tenant::set($this->w);
        $sup = $c->legs()->where('role', 'supervisor')->firstOrFail();
        $this->twilio("jawab/{$c->uuid}/{$sup->id}")->assertSee('coach="'.$to->fresh()->external_id.'"', false);
        $this->actingAs($this->b)->postJson('/app/telepon/tutup')->assertOk();
        Tenant::set($this->w);
        $this->assertSame('completed', $c->fresh()->status);
    }

    public function test_token_browser_bertanda_tangan_benar(): void
    {
        $this->office();
        [$h, $p, $s] = explode('.', TwilioGateway::token($this->a));
        $this->assertSame('twilio-fpa;v=1', json_decode(base64_decode($h), true)['cty']);
        $this->assertSame('SK1', json_decode(base64_decode(strtr($p, '-_', '+/')), true)['iss']);
        $this->assertSame(rtrim(strtr(base64_encode(hash_hmac('sha256', "$h.$p", 'kunci', true)), '+/', '-_'), '='), $s);
    }

    private function wa(array $value): void
    {
        $ch = \App\Models\Channel::where('type', 'whatsapp')->firstOrFail();
        $body = json_encode(['entry' => [['changes' => [['field' => 'calls', 'value' => ['metadata' => ['phone_number_id' => '55']] + $value]]]]]);
        $this->call('POST', '/webhook/whatsapp/'.$ch->uuid, [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_X_HUB_SIGNATURE_256' => 'sha256='.hash_hmac('sha256', $body, 'rhs')], $body)->assertOk();
        Tenant::set($this->w);
    }

    public function test_panggilan_whatsapp_masuk_dan_keluar(): void
    {
        $this->office();
        $ch = $this->channel('whatsapp', ['phone_number_id' => '55', 'access_token' => 't', 'app_secret' => 'rhs']);
        CallQueue::create(['name' => 'CS']);
        $this->online($this->a);
        $this->wa(['contacts' => [['wa_id' => '628111', 'profile' => ['name' => 'Rina']]], 'calls' => [['id' => 'wacid.1', 'from' => '628111000222', 'event' => 'connect', 'direction' => 'USER_INITIATED', 'session' => ['sdp_type' => 'offer', 'sdp' => 'v=0 tawaran']]]]);
        $s = $this->actingAs($this->a)->getJson('/app/telepon/keadaan')->assertOk()->assertJsonPath('ringing.0.offer', 'v=0 tawaran')->json();
        $this->actingAs($this->a)->postJson('/app/telepon/angkat/'.$s['ringing'][0]['leg'], ['sdp' => 'v=0 jawaban'])->assertOk();
        foreach (['pre_accept', 'accept'] as $act) {
            Http::assertSent(fn ($r) => str_ends_with($r->url(), '/55/calls') && $r['action'] === $act && $r['session']['sdp'] === 'v=0 jawaban');
        }
        $this->wa(['calls' => [['id' => 'wacid.1', 'event' => 'terminate', 'status' => 'COMPLETED', 'duration' => 42]]]);
        $c = Call::firstOrFail();
        $this->assertSame(['completed', 42, 'whatsapp'], [$c->status, $c->duration, $c->kind]);
        $this->assertNotNull($c->conversation_id);

        // Keluar: jawaban Meta datang lewat webhook, lalu sampai ke browser petugas.
        $this->actingAs($this->a)->postJson('/app/telepon/panggil', ['conversation_id' => $c->conversation_id, 'offer' => 'v=0 dari kami'])->assertOk();
        Http::assertSent(fn ($r) => str_ends_with($r->url(), '/55/calls') && $r['action'] === 'connect' && $r['to'] === '628111000222');
        Tenant::set($this->w);
        $this->wa(['calls' => [['id' => 'wacid.out', 'event' => 'connect', 'direction' => 'BUSINESS_INITIATED', 'session' => ['sdp_type' => 'answer', 'sdp' => 'v=0 dari meta']]]]);
        $this->wa(['statuses' => [['id' => 'wacid.out', 'type' => 'call', 'status' => 'ACCEPTED']]]);
        $this->actingAs($this->a)->getJson('/app/telepon/keadaan')->assertJsonPath('current.answer', 'v=0 dari meta')->assertJsonPath('current.status', 'active');
        $this->actingAs($this->a)->postJson('/app/telepon/tutup')->assertOk();
        Http::assertSent(fn ($r) => str_ends_with($r->url(), '/55/calls') && $r['action'] === 'terminate');
    }

    public function test_izin_telepon_whatsapp(): void
    {
        $this->office();
        $ch = $this->channel('whatsapp', ['phone_number_id' => '55', 'access_token' => 't', 'app_secret' => 'rhs']);
        \App\Omni\Inbound::process($ch, $ch->driver()->parse(['entry' => [['changes' => [['field' => 'messages', 'value' => ['metadata' => ['phone_number_id' => '55'], 'messages' => [['from' => '628111000222', 'id' => 'w1', 'type' => 'text', 'text' => ['body' => 'Halo']]]]]]]]]));
        $conv = \App\Models\Conversation::firstOrFail();
        $this->actingAs($this->a)->postJson('/app/telepon/izin-wa/'.$conv->id)->assertOk();
        Http::assertSent(fn ($r) => ($r['interactive']['type'] ?? '') === 'call_permission_request' && $r['interactive']['action']['name'] === 'call_permission_request');
        Tenant::set($this->w);
        $until = now()->addDays(7)->timestamp;
        \App\Omni\Inbound::process($ch, $ch->driver()->parse(['entry' => [['changes' => [['field' => 'messages', 'value' => ['metadata' => ['phone_number_id' => '55'], 'messages' => [['from' => '628111000222', 'id' => 'w2', 'type' => 'interactive', 'interactive' => ['type' => 'call_permission_reply', 'call_permission_reply' => ['response' => 'accept', 'is_permanent' => false, 'expiration_timestamp' => $until]]]]]]]]]]));
        $this->assertSame($until, ContactIdentity::firstOrFail()->meta['call_permission']);
    }

    public function test_spasi_di_ujung_webhook_tidak_merusak_tanda_tangan(): void
    {
        $this->office();
        $ai = \App\Models\AiAgent::create(['name' => 'Nia', 'role' => 'cs', 'tone' => 'ramah', 'is_active' => true]);
        $x = $this->twilio('masuk', ['From' => '+628123456789', 'To' => 'x ', 'CallSid' => 'CAsp'])->assertOk();
        $c = Call::firstOrFail();
        $this->twilio("ai/{$c->uuid}?a={$ai->id}", ['SpeechResult' => ' halo ', 'Digits' => ''])->assertOk();
    }

    public function test_ai_menjawab_telepon_lalu_menyerahkan(): void
    {
        $this->office();
        $q = CallQueue::create(['name' => 'CS']);
        $ai = \App\Models\AiAgent::create(['name' => 'Nia', 'role' => 'cs', 'tone' => 'ramah', 'is_active' => true]);
        Tenant::get()->putSettings(['voice.entry' => 'ai:'.$ai->id]);
        $x = $this->twilio('masuk', ['From' => '+628123456789', 'To' => 'x', 'CallSid' => 'CAai'])->assertSee('asisten AI')->assertSee('speech')->getContent();
        $this->twilio($this->attr($x, 'action'), ['SpeechResult' => 'Saya mau bicara dengan admin'])->assertSee('<Conference', false);
        $c = Call::firstOrFail();
        $this->assertSame(['queued', $q->id], [$c->status, $c->queue_id]);
        $this->assertSame(['ai', 'customer'], array_slice(array_column($c->transcript, 'who'), 0, 2));
    }

    public function test_pesan_suara_otomatis_melewati_yang_berhenti_dan_jam_tenang(): void
    {
        $this->office();
        $ok = Contact::create(['name' => 'Ani', 'phone' => '08120000001']);
        $no = Contact::create(['name' => 'Eko', 'phone' => '08120000002', 'opted_out_at' => now()]);
        $d = Dialer::create(['name' => 'Info', 'type' => 'blast', 'status' => 'running', 'script' => 'Halo {{nama}}']);
        foreach ([$ok, $no] as $k) {
            $d->targets()->create(['workspace_id' => $this->w->id, 'contact_id' => $k->id]);
        }
        $this->travelTo(now('Asia/Jakarta')->setTime(23, 0));
        $this->assertSame(0, Switchboard::runBlasts());
        $this->travelTo(now('Asia/Jakarta')->addDay()->setTime(10, 0));
        $this->assertSame(1, Switchboard::runBlasts());
        $c = Call::firstOrFail();
        $x = $this->twilio("siaran/{$c->uuid}")->assertSee('Halo Ani')->getContent();
        $this->twilio($this->attr($x, 'action'), ['Digits' => '9'])->assertSee('tidak akan kami telepon');
        $this->assertNotNull($ok->fresh()->opted_out_at);
        $this->assertSame('stop', $d->targets()->where('contact_id', $no->id)->value('status'));
    }

    public function test_telepon_latihan_tidak_menghubungi_siapa_pun_dan_terpisah_dari_yang_asli(): void
    {
        $this->office();
        Http::fake();
        CallQueue::create(['name' => 'CS']);
        $this->online($this->a);
        $r = $this->actingAs($this->a)->post('/app/telepon/latihan/langkah/masuk', ['From' => '+628123456789', 'CallSid' => 'CApalsu'])->assertOk();
        Tenant::set($this->w);
        $c = Call::where('uuid', $r->headers->get('X-Telepon'))->firstOrFail();
        $this->assertTrue($c->is_simulated);
        $this->assertStringStartsWith('SIM', $c->external_id);
        $leg = $c->legs()->firstOrFail();
        $this->actingAs($this->a)->postJson('/app/telepon/angkat/'.$leg->id)->assertOk();
        $this->assertSame('active', $c->fresh()->status);
        // Webhook asli tidak bisa menyentuh telepon latihan, dan sebaliknya.
        $this->twilio("status/{$c->uuid}", ['CallStatus' => 'completed'])->assertNotFound();
        $real = Call::create(['direction' => 'in', 'provider' => 'twilio', 'status' => 'queued']);
        $this->actingAs($this->a)->post('/app/telepon/latihan/langkah/pesan/'.$real->uuid)->assertNotFound();
        $this->actingAs($this->a)->postJson('/app/telepon/tutup')->assertOk();
        $this->assertSame('completed', $c->fresh()->status);
    }

    public function test_menu_antrean_dan_daftar_disimpan_dari_formulir(): void
    {
        $this->office();
        $this->actingAs($this->a)->post(route('calls.queue'), ['name' => 'CS', 'strategy' => 'all', 'ring_seconds' => 20, 'max_wait' => 60, 'overflow' => 'voicemail', 'is_active' => 1])->assertSessionHasNoErrors();
        Tenant::set($this->w);
        $q = CallQueue::firstOrFail();
        $this->actingAs($this->a)->post(route('calls.menu'), ['name' => 'Utama', 'greeting' => 'Halo', 'options' => [['digit' => '1', 'label' => 'CS', 'target' => 'queue:'.$q->id]]])->assertSessionHasNoErrors();
        $this->actingAs($this->a)->post(route('calls.menu'), ['name' => 'Salah', 'greeting' => 'Halo', 'options' => [['digit' => '1', 'label' => 'CS', 'target' => 'queue:999']]])->assertSessionHasErrors();
        Tenant::set($this->w);
        $this->assertSame(1, CallMenu::count());
        Contact::create(['name' => 'Ani', 'phone' => '08120000001']);
        $this->actingAs($this->a)->post(route('calls.dialers'), ['name' => 'Tindak lanjut', 'type' => 'agent'])->assertRedirect();
        Tenant::set($this->w);
        $this->actingAs($this->a)->get(route('calls.dialer', Dialer::firstOrFail()))->assertOk()->assertSee('Ani');
        foreach (['calls.board', 'calls.report', 'calls.setup'] as $n) {
            $this->actingAs($this->a)->get(route($n))->assertOk();
            $this->actingAs($this->b)->get(route($n))->assertForbidden();
        }
    }
}
