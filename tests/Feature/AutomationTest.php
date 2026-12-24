<?php

namespace Tests\Feature;

use App\Ai\Knowledge;
use App\Models\AiAgent;
use App\Models\AutomationRule;
use App\Models\Campaign;
use App\Models\Channel;
use App\Models\Contact;
use App\Models\Conversation;
use App\Models\Flow;
use App\Models\KbArticle;
use App\Models\Message;
use App\Models\Ticket;
use App\Models\User;
use App\Models\WebhookDelivery;
use App\Omni\Inbound;
use App\Omni\InboundMessage;
use App\Services\Automation;
use App\Services\Campaigns;
use App\Services\Setup;
use App\Services\Sla;
use App\Support\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class AutomationTest extends TestCase
{
    use RefreshDatabase;

    private int $n = 0;

    private function demoChannel(array $x = []): Channel
    {
        return $this->channel('whatsapp', [], $x + ['is_demo' => true, 'status' => 'demo']);
    }

    private function in(Channel $c, string $text, array $payload = [], string $from = '6281234567890'): Conversation
    {
        Inbound::process($c, [new InboundMessage(userId: $from, externalId: 't'.++$this->n, text: $text, payload: $payload, name: 'Sari', phone: $from)]);

        return Conversation::latest('id')->first();
    }

    public function test_alur_bot_menanyakan_menyimpan_dan_menyerahkan_ke_manusia(): void
    {
        $w = $this->shop();
        $c = $this->demoChannel();
        Flow::create(['name' => 'Sambutan', 'trigger' => 'new', 'is_active' => true, 'graph' => ['nodes' => [
            ['id' => 's', 'type' => 'start', 'x' => 0, 'y' => 0, 'data' => []], ['id' => 'b', 'type' => 'buttons', 'x' => 0, 'y' => 0, 'data' => ['text' => 'Mau apa?', 'options' => ['Harga', 'Petugas']]],
            ['id' => 'q', 'type' => 'question', 'x' => 0, 'y' => 0, 'data' => ['text' => 'Kota mana?', 'save_to' => 'city']], ['id' => 'm', 'type' => 'message', 'x' => 0, 'y' => 0, 'data' => ['text' => 'Siap']], ['id' => 'h', 'type' => 'handoff', 'x' => 0, 'y' => 0, 'data' => []],
        ], 'edges' => [['from' => 's', 'to' => 'b', 'port' => 'out'], ['from' => 'b', 'to' => 'q', 'port' => 'opt0'], ['from' => 'b', 'to' => 'h', 'port' => 'opt1'], ['from' => 'q', 'to' => 'm', 'port' => 'out'], ['from' => 'm', 'to' => 'h', 'port' => 'out']]]]);
        $v = $this->in($c, 'Halo');
        $this->assertSame('Mau apa?', $v->messages()->where('direction', 'out')->latest('id')->value('body'));
        $this->in($c, 'Harga', ['choice' => ['id' => 'b:0', 'title' => 'Harga']]);
        $this->assertSame('Kota mana?', $v->messages()->where('direction', 'out')->latest('id')->value('body'));
        $this->in($c, 'Surabaya');
        $v = $v->fresh();
        $this->assertSame('Surabaya', $v->contact->city);
        $this->assertFalse((bool) $v->bot_active);
        $n = $v->messages()->where('sender_type', 'bot')->count();
        $this->in($c, 'Halo lagi');
        $this->assertSame($n, $v->messages()->where('sender_type', 'bot')->count(), 'Bot harus diam setelah diserahkan ke manusia.');
    }

    public function test_otomasi_cocok_per_kata_dan_mencatat_hasil(): void
    {
        $this->shop();
        $c = $this->demoChannel();
        AutomationRule::create(['name' => 'Komplain', 'event' => 'message.received', 'is_active' => true, 'match' => 'all', 'conditions' => [['field' => 'message', 'op' => 'contains', 'value' => 'rusak, cacat']], 'actions' => [['type' => 'add_tag', 'value' => 'Komplain'], ['type' => 'set_priority', 'value' => 'high']]]);
        $v = $this->in($c, 'Merusakkan suasana');
        $this->assertSame([], $v->contact->tags()->pluck('name')->all());
        $this->in($c, 'Barangnya RUSAK');
        $this->assertSame(['Komplain'], $v->contact->tags()->pluck('name')->all());
        $this->assertSame('high', $v->fresh()->priority);
        $this->assertTrue(Automation::containsWord('hai kak', 'hai'));
        $this->assertFalse(Automation::containsWord('bahaya', 'hai'));
    }

    public function test_agen_ai_demo_menjawab_dari_pengetahuan_dan_menyerah_bila_tidak_tahu(): void
    {
        $this->shop();
        $a = KbArticle::create(['title' => 'Jam buka toko', 'slug' => 'jam-buka', 'body' => 'Toko buka setiap hari Senin sampai Sabtu pukul 08.00 sampai 17.00 WIB.', 'status' => 'published']);
        Knowledge::indexArticle($a);
        $g = AiAgent::create(['name' => 'Asisten', 'is_active' => true, 'instructions' => 'Ramah']);
        $c = $this->demoChannel(['ai_agent_id' => $g->id]);
        $v = $this->in($c, 'Jam buka toko kapan ya?');
        $this->assertStringContainsString('08.00', (string) $v->messages()->where('sender_type', 'ai')->latest('id')->value('body'));
        $this->in($c, 'Apakah bisa kirim ke planet Mars pakai roket?');
        $this->assertFalse((bool) $v->fresh()->bot_active);
        $this->assertSame(1, \App\Models\AiQuestion::count());
    }

    public function test_kunci_ai_dipakai_lewat_layanan_kompatibel(): void
    {
        Http::fake(['ai.test/*' => Http::sequence()->push(['choices' => [['message' => ['role' => 'assistant', 'content' => null, 'tool_calls' => [['id' => 'c1', 'type' => 'function', 'function' => ['name' => 'cari_pengetahuan', 'arguments' => '{"pertanyaan":"garansi"}']]]]]], 'usage' => ['prompt_tokens' => 10, 'completion_tokens' => 5]])->push(['choices' => [['message' => ['role' => 'assistant', 'content' => 'Garansi satu tahun.']]], 'usage' => ['prompt_tokens' => 20, 'completion_tokens' => 6]])]);
        $w = $this->shop();
        $w->putSettings(['ai.provider' => 'compatible', 'ai.base_url' => 'https://ai.test/v1', 'ai.model' => 'model-uji']);
        $w->putSecrets(['ai.key' => 'k']);
        Tenant::set($w->fresh());
        $g = AiAgent::create(['name' => 'Asisten', 'is_active' => true, 'tools' => ['cari_pengetahuan']]);
        $v = $this->in($this->demoChannel(['ai_agent_id' => $g->id]), 'Garansinya berapa lama?');
        $this->assertSame('Garansi satu tahun.', $v->messages()->where('sender_type', 'ai')->value('body'));
        $this->assertSame([30, 11], [\App\Models\AiRun::first()->input_tokens, \App\Models\AiRun::first()->output_tokens]);
    }

    public function test_broadcast_menghormati_berhenti_langganan_dan_mencatat_balasan(): void
    {
        $this->shop();
        $c = $this->channel('fonnte', [], ['is_demo' => true, 'status' => 'demo']);
        Contact::create(['name' => 'Sari', 'phone' => '6281200000001']);
        Contact::create(['name' => 'Budi', 'phone' => '6281200000002', 'opted_out_at' => now()]);
        Contact::create(['name' => 'Tanpa nomor']);
        $k = Campaign::create(['name' => 'Promo', 'channel_id' => $c->id, 'body' => 'Halo {{nama_depan}}', 'per_minute' => 60, 'status' => 'draft', 'link_url' => 'https://contoh.test/promo']);
        Tenant::get()->putSettings(['campaign.respect_quiet' => false]);
        Tenant::set(Tenant::get()->fresh());
        Campaigns::launch($k);
        Campaigns::run();
        $this->assertSame(1, $k->recipients()->count());
        $r = $k->recipients()->first();
        $this->assertSame('delivered', $r->status);
        $this->assertStringStartsWith('Halo Sari', $r->message->body);
        $this->assertSame('done', $k->fresh()->status);
        $this->get('/k/'.$r->click_code)->assertRedirect('https://contoh.test/promo');
        $this->assertNotNull($r->fresh()->clicked_at);
        $this->in($c, 'Mau dong', [], '6281200000001');
        $this->assertNotNull($r->fresh()->replied_at);
        $this->in($c, 'STOP', [], '6281200000001');
        $this->assertFalse(Contact::where('name', 'Sari')->first()->canReceiveMarketing());
    }

    public function test_pembagian_bergilir_dan_batas_waktu_balas(): void
    {
        $w = $this->shop();
        foreach (['a', 'b'] as $x) {
            $u = User::create(['name' => 'Agen '.$x, 'email' => $x.'@uji.test', 'password' => bcrypt('x')]);
            Setup::member($w, $u, 'agent');
        }
        \DB::table('workspace_user')->update(['availability' => 'online']);
        User::query()->update(['last_seen_at' => now()]);
        $w->putSettings(['routing.strategy' => 'round_robin']);
        Tenant::set($w->fresh());
        $c = $this->demoChannel();
        $x = collect(range(1, 4))->map(fn ($i) => $this->in($c, 'Halo', [], '62812000000'.$i.'0')->fresh()->assignee_id);
        $this->assertNotNull($x[0]);
        $this->assertGreaterThan(1, $x->unique()->count());
        Conversation::query()->update(['sla_due_at' => now()->subMinute(), 'sla_breached' => false]);
        $this->assertSame(4, Sla::check());
        $this->assertSame(0, Sla::check());
    }

    public function test_tiket_dari_api_mcp_dan_webhook_keluar_bertanda_tangan(): void
    {
        Http::fake(['penerima.test/*' => Http::response('ok')]);
        $w = $this->shop();
        \App\Models\OutgoingWebhook::create(['name' => 'n8n', 'url' => 'https://penerima.test/h', 'events' => ['ticket.created'], 'secret' => 'rahasia', 'format' => 'json', 'is_active' => true]);
        \App\Models\ApiToken::create(['user_id' => $this->owner($w)->id, 'name' => 't', 'hint' => 'x', 'can_write' => true, 'token_hash' => hash('sha256', 'crm_t')]);
        $this->withToken('crm_t')->postJson('/api/v1/tickets', ['subject' => 'Barang belum sampai', 'priority' => 'high'])->assertCreated();
        $this->assertSame(1, Ticket::count());
        $this->assertSame('done', WebhookDelivery::first()->status);
        Http::assertSent(fn ($r) => $r->hasHeader('X-Signature', hash_hmac('sha256', $r->body(), 'rahasia')));
        $this->withToken('crm_t')->postJson('/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/list'])->assertOk()->assertJsonCount(11, 'result.tools');
        $res = $this->withToken('crm_t')->postJson('/mcp', ['jsonrpc' => '2.0', 'id' => 2, 'method' => 'tools/call', 'params' => ['name' => 'daftar_tiket', 'arguments' => []]])->assertOk();
        $this->assertStringContainsString('Barang belum sampai', $res->json('result.content.0.text'));
    }

    public function test_webhook_masuk_membuat_kontak_dan_menjalankan_otomasi(): void
    {
        $w = $this->shop();
        AutomationRule::create(['name' => 'Lead', 'event' => 'webhook.received', 'is_active' => true, 'match' => 'all', 'conditions' => [], 'actions' => [['type' => 'add_tag', 'value' => 'Lead web']]]);
        $url = \App\Support\IncomingHook::url($w);
        Tenant::set(null);
        $this->postJson($url, ['nama' => 'Rudi', 'no_hp' => '0813 1111 2222'])->assertOk();
        $this->postJson($url.'x', ['nama' => 'Rudi'])->assertNotFound();
        Tenant::set($w);
        $this->assertSame(['Lead web'], Contact::where('phone', '6281311112222')->firstOrFail()->tags()->pluck('name')->all());
    }

    public function test_live_chat_dari_pengunjung_sampai_balasan_petugas(): void
    {
        $w = $this->shop();
        $c = $this->channel('webchat');
        Tenant::set(null);
        $t = $this->postJson("/w/{$c->uuid}/mulai", ['page' => 'https://toko.test/'])->assertOk()->json('token');
        $this->postJson("/w/{$c->uuid}/kirim", ['token' => $t, 'text' => 'Halo, stok ada?', 'name' => 'Nina', 'phone' => '081377778888'])->assertOk()->assertJsonPath('messages.0.text', 'Halo, stok ada?');
        Tenant::set($w);
        $v = Conversation::firstOrFail();
        $this->assertSame('Nina', $v->contact->name);
        $this->actingAs($this->owner($w))->postJson('/app/inbox/'.$v->id.'/pesan', ['mode' => 'reply', 'body' => 'Ada kak'])->assertSuccessful();
        $this->postJson("/w/{$c->uuid}/sinkron", ['token' => $t, 'after' => 0])->assertOk()->assertJsonPath('messages.1.text', 'Ada kak');
        $this->postJson("/w/{$c->uuid}/sinkron", ['token' => 'palsu'])->assertNotFound();
        $this->assertFalse((bool) Message::latest('id')->first()->is_simulated);
    }

    public function test_supervisor_diberi_tahu_saat_keluhan_melonjak(): void
    {
        $w = $this->shop();
        $c = $this->demoChannel();
        foreach (range(1, 6) as $i) {
            $this->in($c, 'Barang rusak, saya kecewa', [], '62813000000'.$i.'0');
        }
        \App\Services\Scheduler::minute();
        \App\Services\Scheduler::minute();
        Tenant::set($w);
        $this->assertSame(1, \App\Models\UserNotification::where('title', 'Keluhan melonjak')->count());
    }
}
