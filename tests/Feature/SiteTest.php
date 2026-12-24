<?php

namespace Tests\Feature;

use App\Models\Campaign;
use App\Models\Channel;
use App\Models\Contact;
use App\Models\LeadForm;
use App\Models\Message;
use App\Models\Product;
use App\Models\SitePage;
use App\Support\PageBlocks;
use App\Support\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Landing page, desain email, forum, dan kelas. */
class SiteTest extends TestCase
{
    use RefreshDatabase;

    public function test_landing_page_disusun_dibuka_umum_dan_menerima_lead(): void
    {
        $w = $this->demo();
        $this->as('owner');
        $this->post('/app/halaman', ['type' => 'landing', 'name' => 'Promo Kopi', 'template' => 'promo'])->assertRedirect();
        Tenant::set($w);
        $p = SitePage::where('name', 'Promo Kopi')->sole();
        $f = LeadForm::first();
        $blocks = [
            ['type' => 'hero', 'data' => ['title' => 'Kopi <script>alert(1)</script> Baru', 'button' => 'Klik', 'url' => 'javascript:alert(1)', 'image' => '../../.env', 'align' => 'center', 'tone' => 'brand']],
            ['type' => 'text', 'data' => ['body' => 'Isi **tebal** <img src=x onerror=alert(1)> [jahat](javascript:alert(1))']],
            ['type' => 'products', 'data' => ['title' => 'Produk', 'ids' => [Product::first()->id, 999999]]], ['type' => 'video', 'data' => ['url' => 'https://youtu.be/abcdefghijk']],
            ['type' => 'form', 'data' => ['title' => 'Daftar', 'form' => $f->id]], ['type' => 'tidak-ada', 'data' => []], ['type' => 'countdown', 'data' => ['title' => 'Akhir', 'until' => 'besok']],
        ];
        $this->postJson("/app/halaman/{$p->id}/pratinjau", ['blocks' => $blocks])->assertOk()->assertSee('data-blok', false);
        $this->putJson("/app/halaman/{$p->id}", ['blocks' => $blocks, 'color' => '#aa3300', 'name' => 'Promo Kopi', 'slug' => 'promo-kopi', 'is_published' => false])->assertOk();
        auth()->logout();
        $url = '/h/'.$w->slug.'/promo-kopi';
        $this->get($url)->assertNotFound();
        $this->as('owner');
        $this->get($url)->assertOk()->assertSee('Draf.');
        $this->putJson("/app/halaman/{$p->id}", ['blocks' => $blocks, 'name' => 'Promo Kopi', 'slug' => 'promo-kopi', 'is_published' => true])->assertOk();
        auth()->logout();
        $html = $this->get($url)->assertOk()->getContent();
        foreach (['<script>alert', 'javascript:', 'onerror=alert(1)>', '.env'] as $x) {
            $this->assertStringNotContainsString($x, $html);
        }
        $this->assertStringContainsString('youtube-nocookie.com/embed/abcdefghijk', $html);
        $this->assertStringContainsString('Dibuat Oleh : Harindra Darmawan.', $html);
        $this->assertStringContainsString(route('public.form', $f->slug), $html);
        Tenant::set($w);
        $this->assertSame(5 + 1, count($p->fresh()->blocks));
    }

    public function test_desain_email_dipakai_broadcast_dan_nama_diamankan(): void
    {
        $w = $this->demo();
        $this->as('owner');
        Tenant::set($w);
        $this->travelTo(\Carbon\Carbon::parse('2027-01-05 11:00', 'Asia/Jakarta'));
        $p = SitePage::create(['type' => 'email', 'name' => 'Kabar', 'blocks' => PageBlocks::clean([['type' => 'hero', 'data' => ['title' => 'Halo {{nama}}', 'button' => 'Buka', 'url' => '{{link}}', 'tone' => 'brand']], ['type' => 'video', 'data' => ['url' => 'x']]], 'email'), 'theme' => ['color' => '#112233']]);
        $this->assertCount(1, $p->blocks);
        $c = Channel::where('type', 'email')->first() ?? Channel::create(['type' => 'email', 'name' => 'Email', 'is_demo' => true, 'status' => 'demo']);
        $k = Contact::create(['name' => 'Rani <b>x</b>', 'email' => 'rani@contoh.com']);
        $this->post('/app/broadcast', ['name' => 'Kabar Desember', 'channel_id' => $c->id, 'audience' => 'list', 'audience_ids' => [$k->id], 'per_minute' => 60, 'when' => 'now', 'subject' => 'Kabar', 'site_page_id' => $p->id, 'link_url' => 'https://contoh.com/promo'])->assertSessionHasNoErrors()->assertSessionMissing('gagal');
        Tenant::set($w);
        \App\Services\Campaigns::run();
        $m = Message::where('campaign_id', Campaign::latest('id')->value('id'))->sole();
        $html = $m->payload['html'];
        $this->assertStringContainsString('Halo Rani &lt;b&gt;x&lt;/b&gt;', $html);
        $this->assertStringContainsString('/k/', $html);
        $this->assertStringContainsString('/berhenti/', $html);
        $this->assertStringContainsString('#112233', $html);
        $this->assertStringNotContainsString('{{', $html);
    }

    public function test_forum_dimoderasi_dan_nama_tim_dilindungi(): void
    {
        $w = $this->demo();
        $u = '/komunitas/'.$w->slug;
        $w->putSettings(['community.on' => false]);
        $this->get($u)->assertNotFound();
        $w->putSettings(['community.on' => true, 'community.moderate' => true]);
        $new = ['name' => 'Budi', 'email' => 'budi@contoh.com', 'title' => 'Cara simpan kopi?', 'body' => '<script>x</script> Tolong', 'category' => 'Tips'];
        $this->post($u, ['name' => 'Admin '.$w->name] + $new)->assertSessionHas('gagal');
        $this->post($u, $new)->assertSessionHas('ok');
        Tenant::set($w->fresh());
        $t = \App\Models\ForumTopic::where('title', $new['title'])->sole();
        $this->assertSame('pending', $t->status);
        $this->get($u.'/'.$t->id)->assertNotFound();
        $this->as('supervisor');
        $this->post('/app/forum/'.$t->id.'/balas', ['body' => 'Simpan di wadah kedap udara'])->assertSessionHas('ok');
        Tenant::set($w->fresh());
        $p = $t->posts()->sole();
        $this->post('/app/forum/'.$t->id, ['do' => 'answer', 'post' => $p->id])->assertSessionHas('ok');
        auth()->logout();
        $this->get($u.'/'.$t->id)->assertOk()->assertSee('Jawaban terpilih')->assertSee('Tim '.$w->name)->assertDontSee('<script>x', false)->assertDontSee('budi@contoh.com</', false);
        $this->post($u.'/'.$t->id, ['name' => 'Cici', 'email' => 'cici@contoh.com', 'body' => 'Setuju'])->assertSessionHas('ok');
        Tenant::set($w->fresh());
        $this->assertSame(1, $t->fresh()->replies_count);
        $this->post($u.'/'.$t->id.'/suka');
        $this->post($u.'/'.$t->id.'/suka');
        $this->assertSame(1, $t->fresh()->likes);
    }

    public function test_kelas_berbayar_terbuka_setelah_lunas_sampai_sertifikat(): void
    {
        $w = $this->demo();
        $this->as('owner');
        $this->post('/app/kelas', ['title' => 'Seduh Manual'])->assertRedirect();
        Tenant::set($w);
        $c = \App\Models\Course::where('title', 'Seduh Manual')->sole();
        $this->put('/app/kelas/'.$c->id, ['title' => 'Seduh Manual', 'price' => 150000, 'is_published' => 1, 'certificate' => 1])->assertSessionHas('gagal');
        $this->post("/app/kelas/{$c->id}/pelajaran", ['title' => 'Pembuka', 'body' => 'Isi rahasia satu', 'is_free' => 1]);
        $this->post("/app/kelas/{$c->id}/pelajaran", ['title' => 'Rasio', 'body' => 'Isi rahasia dua', 'video_url' => 'https://youtu.be/abcdefghijk']);
        $this->put('/app/kelas/'.$c->id, ['title' => 'Seduh Manual', 'price' => 150000, 'is_published' => 1, 'certificate' => 1])->assertSessionHas('ok');
        auth()->logout();
        Tenant::set($w);
        [$a, $b] = $c->lessons()->get()->all();
        $url = '/kelas/'.$w->slug.'/'.$c->slug;
        $this->get($url)->assertOk()->assertSee('Rasio')->assertDontSee('Isi rahasia');
        $this->get($url.'?coba='.$a->id)->assertSee('Isi rahasia satu');
        $this->get($url.'?coba='.$b->id)->assertDontSee('Isi rahasia dua');
        $this->post($url, ['name' => 'Dina', 'phone' => '081277778888'])->assertRedirectContains('/invoice/');
        Tenant::set($w);
        $e = $c->enrollments()->sole();
        $this->assertSame([150000.0, 'pending'], [$e->order->total, $e->status]);
        $this->get('/belajar/'.$e->token)->assertRedirectContains('/invoice/');
        Tenant::set($w);
        \App\Services\Orders::markPaid($e->order);
        $this->get('/belajar/'.$e->token)->assertOk()->assertSee('Isi rahasia satu');
        $this->get('/belajar/'.$e->token.'/sertifikat')->assertNotFound();
        $this->post('/belajar/'.$e->token, ['lesson' => $a->id, 'done' => 1, 'next' => $b->id])->assertRedirect('/belajar/'.$e->token.'?p='.$b->id);
        $this->post('/belajar/'.$e->token, ['lesson' => $b->id, 'done' => 1]);
        $this->get('/belajar/'.$e->token.'/sertifikat')->assertOk()->assertSee('Dina');
        // Orang lain yang tahu nomor HP-nya tidak bisa membuka kelasnya.
        $this->post($url, ['name' => 'Penebak', 'phone' => '081277778888'])->assertRedirect()->assertSessionHas('ok')->assertDontSee($e->token);
        Tenant::set($w);
        $this->assertSame(1, $c->enrollments()->count());
    }
}
