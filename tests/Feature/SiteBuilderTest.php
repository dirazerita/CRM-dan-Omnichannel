<?php

namespace Tests\Feature;

use App\Models\SitePage;
use App\Support\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SiteBuilderTest extends TestCase
{
    use RefreshDatabase;

    private function page(string $type, string $name, array $x = []): SitePage
    {
        return SitePage::create($x + ['type' => $type, 'name' => $name, 'title' => $name, 'slug' => \Str::slug($name), 'is_published' => true, 'published_at' => $type === 'post' ? now()->subDay() : null, 'theme' => [], 'blocks' => \App\Support\PageBlocks::clean([['type' => 'text', 'data' => ['body' => 'Isi '.$name]]], $type)]);
    }

    public function test_situs_menu_blog_dan_draf(): void
    {
        $w = $this->demo();
        $u = \App\Models\User::where('email', 'owner@demo.test')->first();
        Tenant::set($w);
        $draf = $this->page('landing', 'Halaman rahasia', ['is_published' => false]);
        $home = $this->page('landing', 'Rumah utama');
        $this->page('post', 'Artikel besok', ['published_at' => now()->addDay()]);
        $this->page('post', 'Artikel kemarin', ['category' => 'Tips <b>']);
        $s = '/situs/'.$w->slug;
        $this->actingAs($u)->postJson('/app/halaman/situs', ['on' => 1, 'home' => $home->id, 'blog_title' => 'Catatan', 'footer' => 'Buka tiap hari', 'menu' => [['label' => 'Depan', 'to' => 'home'], ['label' => 'Rahasia', 'to' => 'page:'.$draf->id], ['label' => 'Lain', 'to' => '', 'items' => [['label' => 'Luar', 'to' => 'url:https://contoh.test/a']]]]])->assertOk();
        // Tujuan berbahaya dan halaman yang tidak ada ditolak.
        $this->postJson('/app/halaman/situs', ['menu' => [['label' => 'X', 'to' => 'url:javascript:alert(1)']]])->assertStatus(422);
        $this->postJson('/app/halaman/situs', ['menu' => [['label' => 'X', 'to' => 'page:999999']]])->assertStatus(422);
        $this->postJson('/app/halaman/situs', ['on' => 1, 'domain' => 'localhost'])->assertStatus(422);
        auth()->logout();
        $this->get($s)->assertOk()->assertSee('Isi Rumah utama')->assertSee('Depan')->assertSee('https://contoh.test/a')->assertDontSee('Rahasia')->assertSee('Dibuat Oleh : Harindra Darmawan. Powered By');
        $this->get($s.'/halaman-rahasia')->assertNotFound();
        $this->get($s.'/blog')->assertOk()->assertSee('Catatan')->assertSee('Artikel kemarin')->assertDontSee('Artikel besok')->assertDontSee('Tips <b>', false);
        $this->get($s.'/blog/artikel-kemarin')->assertOk()->assertSee('Isi Artikel kemarin');
        $this->get($s.'/blog/artikel-besok')->assertNotFound();
        $this->assertNotFalse(simplexml_load_string($this->get($s.'/blog/rss.xml')->assertOk()->assertDontSee('besok')->getContent()));
        $x = $this->get($s.'/sitemap.xml')->assertOk()->assertDontSee('rahasia')->getContent();
        $this->assertNotFalse(simplexml_load_string($x));
        Tenant::set($w->fresh());
        Tenant::get()->putSettings(['site.on' => false]);
        $this->get($s)->assertNotFound();
    }

    public function test_domain_sendiri_membuka_situs_yang_benar(): void
    {
        $w = $this->demo();
        $u = \App\Models\User::where('email', 'owner@demo.test')->first();
        Tenant::set($w);
        $this->page('landing', 'Rumah utama');
        $this->page('post', 'Artikel kemarin');
        $this->actingAs($u)->postJson('/app/halaman/situs', ['on' => 1, 'domain' => 'WWW.Kopinusa.test', 'home' => SitePage::where('slug', 'rumah-utama')->value('id'), 'menu' => [['label' => 'Tulisan', 'to' => 'blog']]])->assertOk()->assertJson(['url' => 'https://www.kopinusa.test/']);
        auth()->logout();
        $d = 'http://www.kopinusa.test';
        $this->get($d.'/')->assertOk()->assertSee('Isi Rumah utama')->assertSee('href="/blog"', false);
        $this->get($d.'/rumah-utama')->assertOk();
        $this->get($d.'/blog/artikel-kemarin')->assertOk()->assertSee('Isi Artikel kemarin');
        $this->get($d.'/toko/'.$w->slug)->assertOk();
        $this->get($d.'/app')->assertRedirectContains((string) parse_url(config('app.url'), PHP_URL_HOST));
        $this->get('http://orang-lain.test/rumah-utama')->assertNotFound();
    }

    public function test_simpan_artikel_dari_editor(): void
    {
        $w = $this->demo();
        $u = \App\Models\User::where('email', 'owner@demo.test')->first();
        Tenant::set($w);
        $this->actingAs($u)->post('/app/halaman', ['type' => 'post', 'name' => 'Blog', 'template' => 'artikel'])->assertRedirect();
        Tenant::set($w);
        $p = SitePage::where('type', 'post')->latest('id')->first();
        $this->assertSame('blog-1', $p->slug);
        $this->putJson('/app/halaman/'.$p->id, ['name' => 'Judul baru', 'title' => 'Judul baru', 'is_published' => true, 'cover' => 'media/999/curian.png', 'category' => 'Kabar', 'published_at' => now()->addDays(2)->format('Y-m-d\TH:i'), 'blocks' => [['type' => 'text', 'data' => ['body' => 'Halo']]], 'theme' => []])->assertOk()->assertSee('terbit');
        Tenant::set($w);
        $p->refresh();
        $this->assertNull($p->cover);
        $this->assertTrue($p->published_at->isFuture());
    }
}
