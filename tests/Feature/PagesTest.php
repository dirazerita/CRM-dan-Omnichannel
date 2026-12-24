<?php

namespace Tests\Feature;

use App\Models;
use App\Support\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/** Buka semua halaman dengan data contoh: tidak boleh ada yang rusak, dan merek harus tampil. */
class PagesTest extends TestCase
{
    use RefreshDatabase;

    private const BRAND = 'Dibuat Oleh : Harindra Darmawan. Powered By';

    /** Alamat data yang butuh isian khusus dan dites di tempat lain. */
    private const SKIP = ['app/telepon/{call}/suara/{what}', 'app/simulator/pesan', 'app/pesanan/label', 'app/kanal/oauth/balik'];

    private function id(string $param, string $uri): mixed
    {
        $class = ['page' => Models\SitePage::class, 'topic' => Models\ForumTopic::class, 'course' => Models\Course::class, 'waForm' => Models\WaForm::class, 'group' => Models\WaGroup::class, 'dialer' => Models\Dialer::class, 'call' => Models\Call::class, 'conversation' => Models\Conversation::class, 'contact' => Models\Contact::class, 'company' => Models\Company::class, 'deal' => Models\Deal::class, 'quote' => Models\Quote::class, 'form' => Models\LeadForm::class, 'ticket' => Models\Ticket::class, 'article' => Models\KbArticle::class, 'order' => Models\Order::class, 'campaign' => Models\Campaign::class, 'rule' => Models\AutomationRule::class, 'flow' => Models\Flow::class, 'agent' => Models\AiAgent::class, 'channel' => Models\Channel::class][$param] ?? null;

        return match (true) {
            str_contains($uri, '{resource}') => null,
            $param === 'campaign' && str_contains($uri, 'ubah') => Models\Campaign::whereIn('status', ['draft', 'scheduled'])->value('id') ?? Models\Campaign::create(['name' => 'Draf uji', 'channel_id' => Models\Channel::value('id'), 'status' => 'draft'])->id,
            $class !== null => $class::value('id'),
            $param === 'key' => 'woocommerce', $param === 'tab' => 'tim', $param === 'section' => 'inbox', $param === 'type' && str_contains($uri, 'kanal') => 'whatsapp', $param === 'type' => 'percakapan',
            default => null,
        };
    }

    public function test_semua_halaman_aplikasi_terbuka_untuk_pemilik(): void
    {
        $w = $this->demo();
        $this->as('owner');
        $bad = [];
        $n = 0;
        foreach (Route::getRoutes() as $route) {
            $uri = $route->uri();
            if (! in_array('GET', $route->methods(), true) || ! str_starts_with($uri, 'app') || in_array($uri, self::SKIP, true)) {
                continue;
            }
            $urls = [];
            if (str_contains($uri, '{resource}')) {
                $urls = array_map(fn ($k) => 'app/kelola/'.$k, ['label', 'kolom', 'tahap', 'tim', 'balasan-cepat', 'makro', 'skor', 'sla', 'voucher', 'tingkat', 'hadiah', 'layanan', 'kategori-artikel', 'survei', 'kriteria', 'target', 'biaya-iklan', 'rangkaian', 'webhook', 'tautan']);
            } elseif (str_contains($uri, '{section}')) {
                $urls = array_map(fn ($k) => 'app/pengaturan/'.$k, array_keys(\App\Support\SettingSections::all()));
            } elseif (str_contains($uri, 'laporan/{tab}')) {
                $urls = array_map(fn ($k) => 'app/laporan/'.$k, array_keys(\App\Http\Controllers\ReportController::TABS));
            } elseif (str_contains($uri, 'kanal/baru/{type}')) {
                $urls = array_map(fn ($k) => 'app/kanal/baru/'.$k, array_keys(\App\Omni\ChannelTypes::all()));
            } elseif (str_contains($uri, 'laporan/ekspor/{type}')) {
                $urls = array_map(fn ($k) => 'app/laporan/ekspor/'.$k, ['percakapan', 'deal', 'pesanan', 'tiket', 'tim']);
            } else {
                Tenant::set($w);
                $u = $uri;
                foreach ($route->parameterNames() as $p) {
                    $v = $this->id($p, $uri);
                    $this->assertNotNull($v, "Tidak ada contoh untuk {{$p}} di {$uri}");
                    $u = str_replace('{'.$p.'}', (string) $v, $u);
                }
                $urls = [$u];
            }
            foreach ($urls as $u) {
                Tenant::set(null);
                $res = $this->get('/'.$u);
                $n++;
                if (! in_array($res->getStatusCode(), [200, 302], true)) {
                    $bad[] = $u.' => '.$res->getStatusCode().' '.($res->exception ? $res->exception->getMessage() : '');

                    continue;
                }
                if ($res->getStatusCode() === 200 && str_contains((string) $res->headers->get('Content-Type'), 'html')) {
                    if (! str_contains($res->getContent(), self::BRAND) || str_contains($res->getContent(), '<?php') || str_contains($res->getContent(), '&lt;?php')) {
                        $bad[] = $u.' => tanpa merek';
                    }
                }
            }
        }
        $this->assertSame([], $bad, implode("\n", $bad));
        $this->assertGreaterThan(100, $n);
    }

    public function test_semua_halaman_publik_terbuka_dan_memuat_merek(): void
    {
        $w = $this->demo();
        Tenant::set($w);
        $web = Models\Channel::where('type', 'webchat')->first();
        $rec = Models\CampaignRecipient::first();
        $q = Models\Quote::whereIn('status', ['sent', 'viewed', 'accepted'])->first();
        $b = Models\Booking::first();
        $urls = ['h/'.$w->slug.'/kopi-kantor', 'komunitas/'.$w->slug, 'komunitas/'.$w->slug.'/'.Models\ForumTopic::where('status', 'open')->value('id'), 'kelas/'.$w->slug, 'kelas/'.$w->slug.'/seduh-manual', 'belajar/'.Models\Enrollment::value('token'), 'masuk/sso', 'toko/'.$w->slug, 'booking/'.$w->slug, 'bantuan/'.$w->slug, 'bantuan/'.$w->slug.'?q=kirim', 'bantuan/'.$w->slug.'/tiket', 'bantuan/'.$w->slug.'/a/'.Models\KbArticle::where('is_internal', false)->where('status', 'published')->value('slug'), 'f/'.Models\LeadForm::value('slug'), 'tiket/'.Models\Ticket::value('token'), 'invoice/'.Models\Order::where('payment_status', 'unpaid')->value('token'), 'invoice/'.Models\Order::where('payment_status', 'paid')->value('token'), 'penawaran/'.$q->token, 'jadwal/'.$b->token, 'nilai/'.Models\SurveyResponse::whereNotNull('answered_at')->value('token'), 'w/'.$web->uuid, 'w/'.$web->uuid.'/coba', 'masuk', 'lupa'];
        if ($rec) {
            $urls[] = 'berhenti/'.$rec->click_code;
        }
        foreach ($urls as $u) {
            Tenant::set(null);
            $this->get('/'.$u)->assertOk()->assertSee(self::BRAND, false)->assertDontSee('<?php');
        }
    }

    public function test_agen_hanya_membuka_yang_diizinkan(): void
    {
        $this->demo();
        $this->as('cs');
        foreach (['app', 'app/inbox', 'app/kontak', 'app/tiket', 'app/pesanan', 'app/deal'] as $u) {
            $this->get('/'.$u)->assertOk();
        }
        foreach (['app/pengaturan/store', 'app/kanal', 'app/anggota', 'app/laporan', 'app/audit', 'app/otomasi', 'app/broadcast', 'app/mutu'] as $u) {
            $this->get('/'.$u)->assertForbidden();
        }
    }

    public function test_tamu_diarahkan_ke_halaman_masuk(): void
    {
        $this->get('/app/inbox')->assertRedirect('/masuk');
    }

    public function test_bisnis_baru_tanpa_data_bisa_membuka_semua_menu(): void
    {
        $this->post('/daftar', ['business' => 'Warung Baru', 'workspace' => 'Warung Baru', 'name' => 'Nita', 'email' => 'nita@uji.test', 'password' => 'rahasia123', 'password_confirmation' => 'rahasia123'])->assertSessionHasNoErrors();
        $this->assertAuthenticated();
        $n = 0;
        foreach (\Illuminate\Support\Facades\Route::getRoutes() as $x) {
            if (! in_array('GET', $x->methods(), true) || ! str_starts_with($x->uri(), 'app') || str_contains($x->uri(), '{') || in_array($x->uri(), ['app/simulator/pesan', 'app/inbox/daftar', 'app/pesanan/label'], true)) {
                continue;
            }
            Tenant::set(null);
            $s = $this->get('/'.$x->uri())->getStatusCode();
            $this->assertContains($s, [200, 302], $x->uri().' menjawab '.$s);
            $n++;
        }
        $this->assertGreaterThan(40, $n);
    }
}
