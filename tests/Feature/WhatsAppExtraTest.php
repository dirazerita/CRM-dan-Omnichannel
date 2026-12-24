<?php

namespace Tests\Feature;

use App\Models\Channel;
use App\Models\Contact;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\MessageTemplate;
use App\Models\WaForm;
use App\Models\WaFormAnswer;
use App\Models\WaGroup;
use App\Omni\WaForms;
use App\Support\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class WhatsAppExtraTest extends TestCase
{
    use RefreshDatabase;

    private function wa(): Channel
    {
        Tenant::set(\App\Models\Workspace::first());
        return Channel::create(['name' => 'WA asli', 'type' => 'whatsapp', 'is_demo' => false, 'status' => 'connected', 'credentials' => ['phone_number_id' => '111', 'waba_id' => '222', 'access_token' => 'tok', 'app_secret' => 'rahasia']]);
    }

    private function hook(Channel $c, string $field, array $value): void
    {
        $p = json_encode(['entry' => [['changes' => [['field' => $field, 'value' => $value + ['metadata' => ['phone_number_id' => '111', 'display_phone_number' => '62211000']]]]]]]);
        $this->call('POST', '/webhook/whatsapp/'.$c->uuid, [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_X_HUB_SIGNATURE_256' => 'sha256='.hash_hmac('sha256', $p, 'rahasia')], $p)->assertOk();
        Tenant::set(\App\Models\Workspace::find($c->workspace_id));
    }

    private function form(Channel $c, array $x = []): WaForm
    {
        return WaForm::create($x + ['channel_id' => $c->id, 'name' => 'Data pemesan', 'title' => 'Data pemesan', 'body' => 'Isi ya', 'cta' => 'Isi', 'done_text' => 'Terima kasih {{nama_depan}}', 'settings' => ['tag' => 'Formulir WA'], 'fields' => [
            ['key' => 'nama', 'label' => 'Nama lengkap', 'type' => 'text', 'required' => true, 'page' => 1, 'save_to' => 'nama'], ['key' => 'ukuran', 'label' => 'Ukuran yang paling Anda butuhkan', 'type' => 'select', 'options' => "S, M, L", 'required' => true, 'page' => 2, 'save_to' => null], ['key' => 'kota', 'label' => 'Kota', 'type' => 'text', 'required' => false, 'page' => 2, 'save_to' => 'kota']]]);
    }

    public function test_formulir_disusun_diterbitkan_dikirim_dan_jawabannya_melengkapi_kontak(): void
    {
        $this->demo();
        $c = $this->wa();
        $f = $this->form($c);
        $j = WaForms::json($f);
        $this->assertCount(2, $j['screens']);
        $this->assertSame('navigate', collect($j['screens'][0]['layout']['children'][0]['children'])->last()['on-click-action']['name']);
        $end = collect($j['screens'][1]['layout']['children'][0]['children'])->last();
        $this->assertSame('${screen.LAYAR_A.form.nama}', $end['on-click-action']['payload']['nama']);
        $this->assertSame('${form.ukuran}', $end['on-click-action']['payload']['ukuran']);
        $this->assertTrue($j['screens'][1]['terminal']);
        // Pertanyaan yang lebih panjang dari batas label ditulis sebagai teks di atasnya.
        $this->assertSame('TextBody', $j['screens'][1]['layout']['children'][0]['children'][0]['type']);

        Http::fake(['*/222/flows' => Http::response(['id' => '999']), '*/999/assets' => Http::response(['success' => true, 'validation_errors' => []]), '*/999/publish' => Http::response(['success' => true]), '*/111/messages' => fn () => Http::response(['messages' => [['id' => uniqid('w')]]])]);
        $this->as('owner');
        $this->post('/app/formulir-wa/'.$f->id.'/terbit')->assertSessionHas('ok');
        Tenant::set(\App\Models\Workspace::find($c->workspace_id));
        $this->assertSame(['PUBLISHED', '999'], [$f->fresh()->status, $f->fresh()->external_id]);

        $this->hook($c, 'messages', ['contacts' => [['wa_id' => '628111222333', 'profile' => ['name' => 'Rani']]], 'messages' => [['from' => '628111222333', 'id' => 'wamid.1', 'type' => 'text', 'text' => ['body' => 'Mau pesan']]]]);
        $conv = Conversation::latest('id')->first();
        $this->postJson('/app/inbox/'.$conv->id.'/pesan', ['mode' => 'form', 'form_id' => $f->id])->assertOk();
        Http::assertSent(fn ($r) => str_ends_with($r->url(), '/111/messages') && ($r['interactive']['type'] ?? '') === 'flow' && $r['interactive']['action']['parameters']['flow_id'] === '999' && $r['interactive']['action']['parameters']['flow_action_payload']['screen'] === 'LAYAR_A');
        Tenant::set(\App\Models\Workspace::find($c->workspace_id));
        $token = $conv->messages()->where('direction', 'out')->latest('id')->first()->payload['wa_form']['token'];
        $this->hook($c, 'messages', ['messages' => [['from' => '628111222333', 'id' => 'wamid.2', 'type' => 'interactive', 'interactive' => ['type' => 'nfm_reply', 'nfm_reply' => ['name' => 'flow', 'body' => 'Sent', 'response_json' => json_encode(['flow_token' => $token, 'nama' => 'Rani Astuti', 'ukuran' => 'M', 'kota' => 'Bandung'])]]]]]);
        $k = Contact::where('phone', '628111222333')->first() ?? Contact::where('name', 'Rani Astuti')->first();
        $this->assertSame(['Rani Astuti', 'Bandung'], [$k->name, $k->city]);
        $this->assertTrue($k->tags->contains('name', 'Formulir WA'));
        $this->assertSame('M', WaFormAnswer::first()->data['Ukuran yang paling Anda butuhkan']);
        $this->assertStringContainsString('Terima kasih Rani', Message::where('direction', 'out')->latest('id')->value('body'));
        // Isian yang diubah setelah terbit harus diterbitkan ulang.
        $this->put('/app/formulir-wa/'.$f->id, ['name' => 'Data pemesan', 'category' => 'OTHER', 'title' => 'Data baru', 'body' => 'Isi', 'cta' => 'Isi', 'fields' => $f->fields])->assertSessionHas('ok');
        Tenant::set(\App\Models\Workspace::find($c->workspace_id));
        $this->assertSame(['DRAFT', null], [$f->fresh()->status, $f->fresh()->external_id]);
    }

    public function test_formulir_di_kanal_demo_bisa_diisi_lewat_simulator(): void
    {
        $this->demo();
        Tenant::set(\App\Models\Workspace::first());
        $c = Channel::where('type', 'whatsapp')->where('is_demo', true)->first();
        $f = $this->form($c);
        $this->as('owner');
        $this->post('/app/formulir-wa/'.$f->id.'/terbit')->assertSessionHas('ok');
        $who = ['channel' => $c->id, 'who' => 'sim-9', 'name' => 'Tono', 'phone' => '081377788899'];
        $this->postJson('/app/simulator', $who + ['text' => 'Halo'])->assertOk();
        Tenant::set(\App\Models\Workspace::find($c->workspace_id));
        $conv = Conversation::latest('id')->first();
        $this->postJson('/app/inbox/'.$conv->id.'/pesan', ['mode' => 'form', 'form_id' => $f->id])->assertOk();
        $m = collect($this->getJson('/app/simulator/pesan?channel='.$c->id.'&who=sim-9&phone=081377788899')->assertOk()->json('messages'))->last(fn ($m) => $m['form']);
        $this->assertSame(['S', 'M', 'L'], $m['form']['fields'][1]['choices']);
        $this->postJson('/app/simulator', $who + ['text' => 'Formulir', 'form_token' => $m['form']['token'], 'form' => ['nama' => 'Tono Wijaya', 'ukuran' => 'L']])->assertOk();
        Tenant::set(\App\Models\Workspace::find($c->workspace_id));
        $this->assertSame('Tono Wijaya', $conv->contact->fresh()->name);
        Http::assertNothingSent();
    }

    public function test_template_carousel_diajukan_dengan_gambar_contoh_lalu_dikirim(): void
    {
        $w = $this->demo();
        Storage::fake('public');
        $c = $this->wa();
        Storage::disk('public')->put($a = 'media/'.$w->id.'/a.jpg', 'x');
        Storage::disk('public')->put($b = 'media/'.$w->id.'/b.jpg', 'y');
        $this->as('owner');
        $base = ['kind' => 'whatsapp', 'channel_id' => $c->id, 'name' => 'Promo Akhir', 'body' => 'Halo {{1}}', 'examples' => ['Budi']];
        $this->post('/app/template', $base + ['cards' => [['image' => $a, 'body' => 'Satu', 'b1' => 'Lihat']]])->assertSessionHas('gagal');
        $this->post('/app/template', $base + ['cards' => [['image' => $a, 'body' => 'Satu', 'b1' => 'Mau ini'], ['image' => $b, 'body' => 'Dua', 'b1' => 'Mau ini']]])->assertSessionHas('ok');
        Tenant::set($w);
        $t = MessageTemplate::where('name', 'promo_akhir')->first();
        $this->assertSame('MARKETING', $t->category);
        Http::fake(['*/app?*' => Http::response(['id' => '777']), '*/777/uploads*' => Http::response(['id' => 'upload:abc']), '*/upload:abc' => Http::response(['h' => 'tanda']), '*/222/message_templates' => Http::response(['id' => '55', 'status' => 'PENDING']), '*/111/messages' => Http::response(['messages' => [['id' => 'w']]])]);
        $this->post('/app/template/'.$t->id.'/ajukan')->assertSessionHas('ok');
        Http::assertSent(fn ($r) => str_ends_with($r->url(), '/message_templates') && $r['components'][1]['type'] === 'CAROUSEL' && count($r['components'][1]['cards']) === 2 && $r['components'][1]['cards'][0]['components'][0]['example']['header_handle'] === ['tanda']);
        Tenant::set($w);
        $k = Contact::where('phone', '!=', null)->first();
        $conv = \App\Omni\Outbound::conversationFor($k, $c);
        \App\Omni\Outbound::send($conv, $t->fresh()->message(['Sari']));
        Http::assertSent(function ($r) {
            $x = $r['template']['components'][1] ?? null;

            return $x && $x['type'] === 'carousel' && $x['cards'][1]['card_index'] === 1 && str_contains($x['cards'][1]['components'][0]['parameters'][0]['image']['link'], 'b.jpg') && $x['cards'][0]['components'][1]['parameters'][0]['payload'] === 'Mau ini';
        });
    }

    public function test_grup_dibuat_pesannya_masuk_satu_percakapan_dan_balasan_ke_grup(): void
    {
        $this->demo();
        $c = $this->wa();
        Http::fake(['*/111/groups' => Http::response(['request_id' => 'req1']), '*/111/messages' => Http::response(['messages' => [['id' => 'w9']]])]);
        $this->as('owner');
        $this->post('/app/grup-wa', ['channel_id' => $c->id, 'subject' => 'Reseller Jakarta'])->assertSessionHas('ok');
        $this->hook($c, 'group_lifecycle_update', ['groups' => [['type' => 'group_create', 'request_id' => 'req1', 'group_id' => 'G1', 'invite_link' => 'https://chat.whatsapp.com/abc']]]);
        $g = WaGroup::latest('id')->first();
        $this->assertSame(['active', 'https://chat.whatsapp.com/abc'], [$g->status, $g->invite_link]);
        $n = Contact::count();
        foreach ([['62811', 'Ani', 'Stok ada?'], ['62822', 'Bayu', 'Saya juga mau 081234567890']] as $i => [$from, $name, $text]) {
            $this->hook($c, 'messages', ['contacts' => [['wa_id' => $from, 'profile' => ['name' => $name]]], 'messages' => [['from' => $from, 'group_id' => 'G1', 'id' => 'g'.$i, 'type' => 'text', 'text' => ['body' => $text]]]]);
        }
        $conv = Conversation::where('kind', 'group')->where('contact_id', $g->contact_id)->sole();
        $this->assertSame([2, $n, null], [$conv->messages()->count(), Contact::count(), $conv->contact->phone]);
        $this->assertSame('Bayu', $conv->messages()->latest('id')->first()->payload['author']['name']);
        $this->assertCount(2, $g->fresh()->members);
        $this->postJson('/app/inbox/'.$conv->id.'/pesan', ['mode' => 'reply', 'body' => 'Ada semua'])->assertOk();
        Http::assertSent(fn ($r) => str_ends_with($r->url(), '/messages') && $r['recipient_type'] === 'group' && $r['to'] === 'G1');
    }

    public function test_riwayat_dari_hp_masuk_tanpa_membangunkan_bot(): void
    {
        $this->demo();
        $c = $this->wa();
        $before = Message::where('sender_type', 'bot')->count();
        $this->hook($c, 'smb_app_state_sync', ['state_sync' => [['type' => 'contact', 'action' => 'add', 'contact' => ['full_name' => 'Pak Hadi', 'phone_number' => '628999000111']]]]);
        $this->hook($c, 'history', ['history' => [['metadata' => ['phase' => 0, 'progress' => 40], 'threads' => [['id' => '628999000111', 'messages' => [
            ['from' => '628999000111', 'id' => 'h1', 'timestamp' => '1764547200', 'type' => 'text', 'text' => ['body' => 'Harga berapa?']], ['from' => '62211000', 'to' => '628999000111', 'id' => 'h2', 'timestamp' => '1764547260', 'type' => 'text', 'text' => ['body' => 'Rp50.000 pak']], ['from' => '628999000111', 'id' => 'h3', 'timestamp' => '1764547300', 'type' => 'media_placeholder']]]]]]]);
        $k = Contact::where('phone', '628999000111')->sole();
        $conv = $k->conversations()->sole();
        $this->assertSame(['Pak Hadi', 'resolved', 0, 3], [$k->name, $conv->status, (int) $conv->unread_count, $conv->messages()->count()]);
        $this->assertSame('2025-12-01', $conv->messages()->first()->created_at->toDateString());
        $this->assertSame('out', $conv->messages()->where('external_id', 'h2')->first()->direction);
        $this->assertSame($before, Message::where('sender_type', 'bot')->count());
        $this->assertSame(40, $c->fresh()->state['coexist']['progress']);
        // Dikirim ulang tidak menggandakan.
        $this->hook($c, 'history', ['history' => [['metadata' => ['progress' => 100], 'threads' => [['id' => '628999000111', 'messages' => [['from' => '628999000111', 'id' => 'h1', 'type' => 'text', 'text' => ['body' => 'Harga berapa?']]]]]]]]);
        $this->assertSame(3, $conv->messages()->count());
    }

    public function test_pesan_suara_ditulis_jadi_teks_sebelum_dibaca_bot(): void
    {
        $w = $this->demo();
        Storage::fake('public');
        $c = $this->wa();
        config(['app.skip_dns_check' => true]);
        $w->putSettings(['ai.stt_url' => 'https://suara.contoh.com/v1', 'ai.stt_model' => 'whisper-1']);
        $w->putSecrets(['ai.stt_key' => 'k']);
        Http::fake(['*/media9*' => Http::response(['url' => 'https://lookaside.fbsbx.com/x']), 'lookaside.fbsbx.com/*' => Http::response("OggS\x00\x02".str_repeat("\x00", 20)."\x01\x13OpusHead\x01\x01\x38\x01\x80\xbb\x00\x00\x00\x00\x00", 200, ['Content-Type' => 'audio/ogg']), 'suara.contoh.com/*' => Http::response(['text' => 'Apakah toko buka hari Minggu?']), '*' => fn () => Http::response(['messages' => [['id' => uniqid('w')]]])]);
        $this->hook($c, 'messages', ['contacts' => [['wa_id' => '628555', 'profile' => ['name' => 'Ina']]], 'messages' => [['from' => '6285550001111', 'id' => 'v1', 'type' => 'audio', 'audio' => ['id' => 'media9', 'mime_type' => 'audio/ogg', 'voice' => true]]]]);
        $m = Message::where('external_id', 'v1')->sole();
        $this->assertSame(['Apakah toko buka hari Minggu?', true, 'audio'], [$m->body, $m->payload['transcribed'], $m->type]);
    }
}
