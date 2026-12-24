<?php

namespace Database\Seeders;

use App\Ai\Knowledge;
use App\Models;
use App\Omni\Inbound;
use App\Omni\InboundMessage;
use App\Omni\Outbound;
use App\Services\Bookings;
use App\Services\Campaigns;
use App\Services\Conversations;
use App\Services\Deals;
use App\Services\Loyalty;
use App\Services\Orders;
use App\Services\Router;
use App\Services\Setup;
use App\Services\Surveys;
use App\Services\Tickets;
use App\Support\Tenant;
use Carbon\Carbon;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

/** Ruang kerja contoh. Semua orang, nomor, dan pesan di sini rekaan; semua kanal berjalan dalam mode demo. */
class DemoSeeder extends Seeder
{
    private array $u = [];

    private array $ch = [];

    public function run(): void
    {
        if (Models\Workspace::where('is_demo', true)->exists()) {
            $this->command?->warn('Ruang demo sudah ada.');

            return;
        }
        mt_srand(7);
        foreach (['owner' => 'Harum Prasetyo', 'supervisor' => 'Dian Lestari', 'cs' => 'Raka Mahendra', 'cs2' => 'Nadia Putri', 'sales' => 'Bagus Santoso'] as $k => $n) {
            $this->u[$k] = Models\User::create(['name' => $n, 'email' => $k.'@demo.test', 'password' => 'demo12345', 'job_title' => ['owner' => 'Pemilik', 'supervisor' => 'Supervisor CS', 'cs' => 'Agen CS', 'cs2' => 'Agen CS', 'sales' => 'Sales'][$k], 'is_operator' => $k === 'owner']);
        }
        $now = Carbon::now();
        Carbon::setTestNow($now->copy()->subDays(40));
        $ws = Setup::workspace('Toko Kopi Nusa', $this->u['owner'], ['is_demo' => true]);
        foreach (['supervisor' => 'supervisor', 'cs' => 'agent', 'cs2' => 'agent', 'sales' => 'sales'] as $k => $role) {
            Setup::member($ws, $this->u[$k], $role, ['max_chats' => $role === 'agent' ? 25 : 0]);
        }
        Tenant::run($ws, function () use ($ws, $now) {
            $this->settings($ws);
            $this->channels();
            $this->catalog();
            $this->knowledge();
            $this->automation();
            $contacts = $this->contacts();
            $this->history($contacts, $now);
            Carbon::setTestNow($now->copy()->subHours(6));
            $this->sales($contacts, $now);
            $this->campaign($now);
            $away = $ws->setting('inbox.away');
            $ws->putSettings(['inbox.away' => null]);
            $this->live($now);
            $ws->putSettings(['inbox.away' => $away]);
            Carbon::setTestNow($now);
            $this->extras($contacts, $now);
        });
        Carbon::setTestNow();
        auth()->logout();
    }

    private function settings(Models\Workspace $ws): void
    {
        $ws->putSettings([
            'inbox.welcome' => 'Halo {{nama_depan}}, terima kasih sudah menghubungi Toko Kopi Nusa. Sebentar ya, tim kami segera membalas.',
            'inbox.away' => 'Halo {{nama_depan}}, kami sedang tutup. Kami buka Senin sampai Sabtu jam 08.00 sampai 17.00 dan akan membalas begitu buka.',
            'routing.strategy' => 'round_robin', 'loyalty.on' => true, 'loyalty.rupiah_per_point' => 10000, 'loyalty.point_value' => 100, 'sales.repeat' => true, 'store.flat_shipping' => 15000, 'store.on' => true,
            'store.bank_accounts' => "Bank Contoh 000-000-0000 a.n. Toko Kopi Nusa (rekening contoh)", 'cost.wa_marketing' => 620, 'cost.wa_utility' => 380, 'cost.sms' => 450,
        ]);
        foreach ([['CS', 'round_robin', ['cs', 'cs2']], ['Sales', 'least_busy', ['sales']]] as [$n, $r, $m]) {
            Models\Team::create(['name' => $n, 'routing' => $r])->users()->attach(array_map(fn ($k) => $this->u[$k]->id, $m));
        }
        foreach (['Grosir' => '#6d28d9', 'Pelanggan setia' => '#0b6b53', 'Komplain' => '#be123c', 'Calon reseller' => '#b45309', 'Kafe' => '#1d4ed8'] as $n => $c) {
            Models\Tag::create(['name' => $n, 'color' => $c]);
        }
        Models\CustomField::create(['entity' => 'contact', 'key' => 'jenis_usaha', 'label' => 'Jenis usaha', 'type' => 'select', 'options' => "Rumahan\nKafe\nRestoran\nKantor", 'position' => 0]);
        Models\CustomField::create(['entity' => 'contact', 'key' => 'kebutuhan_bulanan', 'label' => 'Kebutuhan per bulan (kg)', 'type' => 'number', 'position' => 1]);
        Models\CustomField::create(['entity' => 'deal', 'key' => 'jenis_kerja_sama', 'label' => 'Jenis kerja sama', 'type' => 'select', 'options' => "Pasokan rutin\nSekali beli\nReseller", 'position' => 0]);
        foreach ([['Pertanyaan harga', 'message.received', 'harga,berapa,pricelist', 10], ['Minta grosir', 'message.received', 'grosir,reseller,karton', 20], ['Pesanan lunas', 'order.paid', null, 25], ['Isi formulir', 'form.submitted', null, 15]] as [$n, $e, $k, $p]) {
            Models\ScoreRule::create(['name' => $n, 'event' => $e, 'keyword' => $k, 'points' => $p]);
        }
        foreach ([['Perunggu', '#92400e', 0, 1, 'Poin setiap belanja'], ['Perak', '#64748b', 500000, 1.25, 'Poin 1,25 kali'], ['Emas', '#a16207', 2000000, 1.5, 'Poin 1,5 kali dan prioritas kirim']] as [$n, $c, $m, $x, $p]) {
            Models\LoyaltyTier::create(['name' => $n, 'color' => $c, 'min_spend' => $m, 'multiplier' => $x, 'perks' => $p]);
        }
        Models\Reward::create(['name' => 'Gratis drip bag', 'description' => 'Satu kotak isi 5', 'points' => 60, 'stock' => 50]);
        Models\Reward::create(['name' => 'Potongan ongkir', 'description' => 'Sampai Rp20.000', 'points' => 40]);
        Models\Voucher::create(['code' => 'NUSA10', 'type' => 'percent', 'value' => 10, 'min_order' => 150000, 'max_discount' => 50000, 'quota' => 200]);
    }

    private function channels(): void
    {
        foreach (['whatsapp' => 'WhatsApp Toko', 'instagram' => 'Instagram @kopinusa', 'messenger' => 'Facebook Kopi Nusa', 'telegram' => 'Telegram Bot', 'tokopedia' => null, 'shopee' => 'Shopee Kopi Nusa', 'email' => 'halo@kopinusa.test', 'tiktokshop' => 'TikTok Shop'] as $t => $n) {
            if ($n && isset(\App\Omni\ChannelTypes::all()[$t])) {
                $this->ch[$t] = Models\Channel::create(['type' => $t, 'name' => $n, 'is_demo' => true, 'status' => 'demo', 'last_inbound_at' => now()]);
            }
        }
        foreach ([['konfirmasi_pesanan', 'UTILITY', 'Halo {{1}}, pesanan {{2}} sudah kami terima. Total {{3}}. Terima kasih.', ['{{nama_depan}}', 'INV-0001', 'Rp150.000']], ['promo_akhir_tahun', 'MARKETING', "Halo {{1}}, akhir tahun ini semua biji kopi diskon 10%.\n\nPakai kode NUSA10 sampai 31 Desember.", ['{{nama_depan}}']], ['pengingat_pembayaran', 'UTILITY', 'Halo {{1}}, pesanan {{2}} belum dibayar. Bayar sebelum besok supaya stoknya tetap kami simpan.', ['{{nama_depan}}', 'INV-0001']]] as [$n, $c, $b, $ex]) {
            Models\MessageTemplate::create(['channel_id' => $this->ch['whatsapp']->id, 'name' => $n, 'category' => $c, 'body' => $b, 'examples' => $ex, 'status' => 'APPROVED', 'buttons' => $c === 'MARKETING' ? [['type' => 'QUICK_REPLY', 'text' => 'Lihat produk']] : null]);
        }
        foreach ([['halo', 'Sapaan', 'Halo kak {{nama_depan}}, saya {{agen}} dari {{bisnis}}. Ada yang bisa saya bantu?'], ['ongkir', 'Info ongkir', 'Untuk ongkir, boleh minta kecamatan dan kota tujuannya kak? Kami kirim lewat JNE, J&T, dan SiCepat.'], ['rekening', 'Cara bayar', 'Pembayaran bisa lewat transfer bank, QRIS, atau virtual account. Tautan bayarnya saya kirim ya kak.'], ['grosir', 'Harga grosir', 'Harga grosir berlaku mulai 10 kg per jenis kopi. Boleh tahu kebutuhan per bulannya, kak?'], ['maaf', 'Permintaan maaf', 'Mohon maaf atas ketidaknyamanannya, kak {{nama_depan}}. Saya cek dulu dan kabari sebelum jam 5 sore hari ini.'], ['terimakasih', 'Penutup', 'Sama-sama kak {{nama_depan}}. Selamat menikmati kopinya.']] as [$s, $t, $b]) {
            Models\CannedResponse::create(['shortcut' => $s, 'title' => $t, 'body' => $b, 'category' => 'Umum']);
        }
        Models\Macro::create(['name' => 'Tangani komplain', 'actions' => [['type' => 'set_priority', 'value' => 'high'], ['type' => 'add_tag', 'value' => 'Komplain'], ['type' => 'create_ticket', 'value' => 'Komplain dari {{nama}}']]]);
        Models\Macro::create(['name' => 'Oper ke sales grosir', 'actions' => [['type' => 'add_tag', 'value' => 'Grosir'], ['type' => 'create_deal', 'value' => 'Grosir {{nama}}'], ['type' => 'assign_user', 'value' => $this->u['sales']->id]]]);
    }

    private function catalog(): void
    {
        foreach ([['KN-GAY-250', 'Gayo Arabika 250 g', 'Biji kopi', 85000, 48000, 64, 270, 30, 'Asam lembut, wangi rempah, aftertaste cokelat.'], ['KN-TOR-250', 'Toraja Sapan 250 g', 'Biji kopi', 92000, 54000, 41, 270, 30, 'Tebal, manis gula merah, sedikit herbal.'], ['KN-KIN-250', 'Kintamani 250 g', 'Biji kopi', 88000, 50000, 18, 270, 30, 'Segar seperti jeruk, ringan.'], ['KN-ROB-1000', 'Robusta Temanggung 1 kg', 'Biji kopi', 135000, 82000, 120, 1050, 30, 'Cocok untuk kopi susu dan espresso.'], ['KN-DRIP-10', 'Drip bag campuran isi 10', 'Siap seduh', 65000, 32000, 90, 180, 14, 'Seduh di kantor tanpa alat.'], ['KN-COLD-1L', 'Cold brew botol 1 liter', 'Siap minum', 78000, 35000, 0, 1100, 7, 'Tahan 14 hari di kulkas.'], ['KN-V60', 'V60 keramik ukuran 02', 'Alat seduh', 145000, 90000, 17, 700, null, 'Termasuk 40 lembar kertas saring.'], ['KN-GRIND', 'Gilingan tangan baja', 'Alat seduh', 320000, 210000, 9, 900, null, 'Ukuran giling bisa diatur 24 tingkat.']] as [$sku, $n, $cat, $p, $cost, $st, $w, $re, $d]) {
            Models\Product::create(['sku' => $sku, 'name' => $n, 'category' => $cat, 'price' => $p, 'cost' => $cost, 'stock' => $st, 'weight' => $w, 'reorder_days' => $re, 'description' => $d]);
        }
        Models\Service::create(['name' => 'Kelas seduh manual', 'description' => 'Belajar V60 dan french press, 2 jam', 'duration' => 120, 'capacity' => 6, 'price' => 250000, 'deposit' => 50000]);
        Models\Service::create(['name' => 'Cicip kopi untuk kafe', 'description' => 'Pilih campuran biji untuk menu kafe Anda', 'duration' => 60, 'capacity' => 1, 'price' => 0, 'staff_ids' => [$this->u['sales']->id]]);
    }

    private function knowledge(): void
    {
        $cats = collect([['Pengiriman', 'Ongkir, kurir, dan lama sampai', 'truck'], ['Pembayaran', 'Cara bayar dan konfirmasi', 'credit-card'], ['Produk', 'Memilih dan menyimpan kopi', 'coffee']])->map(fn ($c, $i) => Models\KbCategory::create(['name' => $c[0], 'description' => $c[1], 'icon' => $c[2], 'position' => $i]));
        foreach ([[0, 'Berapa lama pengiriman pesanan?', "Pesanan yang lunas sebelum jam 14.00 dikirim di hari yang sama, Senin sampai Sabtu.\n\n- Jawa: 1 sampai 3 hari\n- Sumatra, Bali, Kalimantan, Sulawesi: 3 sampai 6 hari\n- Maluku dan Papua: 5 sampai 10 hari\n\nNomor resi dikirim otomatis lewat chat begitu paket diserahkan ke kurir."], [0, 'Apakah bisa kirim di hari yang sama?', 'Bisa untuk area Surabaya lewat kurir instan. Pesan sebelum jam 15.00 dan pilih kurir instan saat checkout.'], [1, 'Cara bayar pesanan', "Kami menerima transfer bank, QRIS, dan virtual account.\n\n1. Buka tautan invoice yang kami kirim.\n2. Pilih cara bayar.\n3. Selesaikan pembayaran sebelum 24 jam.\n\nPembayaran lewat QRIS dan virtual account tercatat otomatis."], [1, 'Kebijakan pengembalian barang', 'Barang rusak atau salah kirim bisa ditukar dalam 7 hari setelah diterima. Kirim foto barang dan kemasannya lewat chat. Ongkir penukaran kami tanggung.'], [2, 'Cara menyimpan biji kopi', 'Simpan di wadah kedap udara, jauh dari sinar matahari dan panas. Rasa terbaik di minggu ke-2 sampai ke-6 setelah tanggal sangrai. Jangan disimpan di kulkas.'], [2, 'Harga grosir dan reseller', 'Harga grosir berlaku mulai 10 kg per jenis dengan potongan 15 persen, dan mulai 50 kg potongan 22 persen. Reseller mendapat foto produk dan pengiriman atas nama toko sendiri.']] as [$c, $t, $b]) {
            $a = Models\KbArticle::create(['kb_category_id' => $cats[$c]->id, 'user_id' => $this->u['supervisor']->id, 'title' => $t, 'slug' => Str::slug($t), 'excerpt' => Str::limit(preg_replace('/\s+/', ' ', $b), 140), 'body' => $b, 'status' => 'published', 'views' => mt_rand(20, 300), 'helpful' => mt_rand(5, 40), 'unhelpful' => mt_rand(0, 4)]);
            Knowledge::indexArticle($a);
        }
        $s = Models\AiSource::create(['type' => 'text', 'title' => 'Tentang toko', 'content' => "T: Jam buka toko?\nJ: Kami buka Senin sampai Sabtu jam 08.00 sampai 17.00. Pesanan online tetap masuk di luar jam itu.\n\nT: Di mana alamat toko?\nJ: Toko kami di Surabaya, dan semua produk bisa dikirim ke seluruh Indonesia.\n\nT: Apakah kopinya bisa digiling?\nJ: Bisa, gratis. Tulis alat seduh Anda di catatan pesanan supaya ukuran gilingannya pas."]);
        Knowledge::ingest($s);
        $agent = Models\AiAgent::create(['name' => 'Nusa', 'role' => 'cs', 'tone' => 'ramah', 'instructions' => 'Bantu pelanggan memilih kopi, menjawab pertanyaan pengiriman, dan mengecek pesanan. Tanyakan alat seduh pelanggan sebelum menyarankan produk.', 'guardrails' => "Jangan menjanjikan diskon yang tidak ada di pengetahuan.\nJangan membahas pesaing.", 'handoff_rules' => 'Serahkan ke manusia untuk komplain, pengembalian uang, dan pembelian di atas 10 kg.', 'tools' => ['cari_pengetahuan', 'cari_produk', 'cek_pesanan', 'cek_jadwal', 'simpan_data_kontak', 'beri_label', 'buat_pesanan', 'buat_booking', 'buat_tiket', 'serahkan_ke_manusia'], 'approval_tools' => ['buat_pesanan']]);
        $this->ch['telegram']->update(['ai_agent_id' => $agent->id]);
        Models\Channel::where('type', 'webchat')->update(['ai_agent_id' => $agent->id]);
        foreach ([['Berapa lama kirim ke Papua?', '5 sampai 10 hari', false], ['Saya mau komplain, barang rusak', null, true], ['Jam buka toko?', '08.00', false]] as [$q, $m, $h]) {
            Models\AiTest::create(['ai_agent_id' => $agent->id, 'question' => $q, 'must_contain' => $m, 'expect_handoff' => $h]);
        }
    }

    private function automation(): void
    {
        $g = ['nodes' => [
            ['id' => 'a', 'type' => 'start', 'x' => 40, 'y' => 200, 'data' => []],
            ['id' => 'b', 'type' => 'buttons', 'x' => 300, 'y' => 170, 'data' => ['text' => 'Halo {{nama_depan}}, mau dibantu apa hari ini?', 'options' => ['Lihat produk', 'Harga grosir', 'Bicara dengan CS']]],
            ['id' => 'c', 'type' => 'products', 'x' => 620, 'y' => 40, 'data' => ['text' => 'Ini pilihan kopi kami:', 'category' => 'Biji kopi']],
            ['id' => 'd', 'type' => 'question', 'x' => 620, 'y' => 230, 'data' => ['text' => 'Berapa kebutuhan kopi per bulan, dalam kg?', 'save_to' => 'kebutuhan', 'validate' => 'number']],
            ['id' => 'e', 'type' => 'action', 'x' => 920, 'y' => 230, 'data' => ['action' => 'add_tag', 'value' => 'Grosir']],
            ['id' => 'f', 'type' => 'handoff', 'x' => 1210, 'y' => 230, 'data' => ['text' => 'Terima kasih. Tim sales kami akan melanjutkan obrolan ini.']],
            ['id' => 'g', 'type' => 'handoff', 'x' => 620, 'y' => 420, 'data' => ['text' => 'Baik, saya sambungkan ke tim kami ya.']],
            ['id' => 'h', 'type' => 'end', 'x' => 920, 'y' => 40, 'data' => ['text' => 'Ketik MENU kalau butuh bantuan lagi.']],
        ], 'edges' => [['from' => 'a', 'port' => 'out', 'to' => 'b'], ['from' => 'b', 'port' => 'opt0', 'to' => 'c'], ['from' => 'b', 'port' => 'opt1', 'to' => 'd'], ['from' => 'b', 'port' => 'opt2', 'to' => 'g'], ['from' => 'c', 'port' => 'out', 'to' => 'h'], ['from' => 'd', 'port' => 'out', 'to' => 'e'], ['from' => 'e', 'port' => 'out', 'to' => 'f']]];
        $f = Models\Flow::create(['name' => 'Menu utama', 'trigger' => 'keyword', 'keywords' => 'menu,katalog', 'draft' => $g, 'graph' => $g, 'version' => 1, 'is_active' => true]);
        $f->versions()->create(['version' => 1, 'graph' => $g, 'user_id' => $this->u['owner']->id]);
        foreach ([['Tandai calon reseller', 'message.received', [['field' => 'message', 'op' => 'contains', 'value' => 'grosir, reseller, kulakan']], [['type' => 'add_tag', 'value' => 'Calon reseller'], ['type' => 'set_priority', 'value' => 'high']], true], ['Komplain naik ke supervisor', 'message.received', [['field' => 'sentiment', 'op' => 'is', 'value' => 'negatif']], [['type' => 'add_tag', 'value' => 'Komplain'], ['type' => 'notify_managers', 'value' => 'Pelanggan kecewa: {{nama}}']], true], ['Balas komentar harga lewat DM', 'comment.received', [['field' => 'message', 'op' => 'contains', 'value' => 'harga, berapa, info']], [['type' => 'private_reply', 'value' => 'Halo {{nama_depan}}, terima kasih sudah tertarik. Daftar harga lengkapnya kami kirim di sini ya.']], false], ['Ucapan ulang tahun', 'contact.birthday', [], [['type' => 'send_message', 'value' => 'Selamat ulang tahun {{nama_depan}}! Ada 50 poin tambahan untuk Anda dari {{bisnis}}.'], ['type' => 'add_points', 'value' => 50]], false]] as [$n, $e, $c, $a, $once]) {
            Models\AutomationRule::create(['name' => $n, 'event' => $e, 'conditions' => $c, 'actions' => $a, 'once_per_contact' => $once]);
        }
        Models\Sequence::create(['name' => 'Setelah belanja pertama', 'channel_id' => $this->ch['whatsapp']->id, 'steps' => [['days' => 3, 'hours' => 0, 'body' => 'Halo {{nama_depan}}, bagaimana kopinya? Kalau butuh tips menyeduh, balas saja pesan ini.'], ['days' => 21, 'hours' => 0, 'body' => 'Halo {{nama_depan}}, stok kopinya mungkin mulai habis. Pakai kode NUSA10 untuk pesanan berikutnya.']]]);
        Models\LeadForm::create(['name' => 'Daftar reseller', 'slug' => 'daftar-reseller-kopi-nusa', 'headline' => 'Jadi reseller Kopi Nusa', 'description' => 'Isi data berikut. Tim kami menghubungi Anda dalam satu hari kerja.', 'fields' => [['key' => 'nama', 'label' => 'Nama lengkap', 'type' => 'text', 'required' => true], ['key' => 'telepon', 'label' => 'Nomor WhatsApp', 'type' => 'phone', 'required' => true], ['key' => 'kota', 'label' => 'Kota', 'type' => 'text', 'required' => true], ['key' => 'kebutuhan', 'label' => 'Kebutuhan per bulan', 'type' => 'select', 'options' => "Di bawah 10 kg\n10 sampai 50 kg\nDi atas 50 kg", 'required' => false]], 'settings' => ['tag' => 'Calon reseller', 'create_deal' => true, 'thanks' => 'Terima kasih. Kami segera menghubungi Anda.'], 'views' => 214]);
        Models\ChatLink::create(['name' => 'QR meja kafe', 'code' => 'meja-kafe', 'channel_id' => $this->ch['whatsapp']->id, 'target' => 'https://wa.me/620000000000', 'text' => 'Halo, saya dari QR di meja kafe', 'source' => 'qr-kafe', 'clicks' => 87]);
    }

    private function contacts(): array
    {
        $names = ['Sari Wulandari', 'Andi Pratama', 'Dewi Lestari', 'Rizky Maulana', 'Putri Ayu', 'Fajar Nugroho', 'Maya Anggraini', 'Yusuf Hidayat', 'Rina Kartika', 'Agus Setiawan', 'Lina Marlina', 'Hendra Gunawan', 'Tika Amelia', 'Dimas Saputra', 'Ratna Sari', 'Eko Prabowo', 'Intan Permata', 'Bayu Firmansyah', 'Wulan Dari', 'Arif Rahman', 'Nia Ramadhani', 'Joko Susilo', 'Fitri Handayani', 'Galih Pamungkas', 'Citra Kirana', 'Surya Darma', 'Vina Melati', 'Teguh Wibowo', 'Ayu Lestari', 'Reza Akbar', 'Mira Safitri', 'Doni Kurnia', 'Siska Amalia', 'Ilham Fauzi', 'Laras Ati', 'Budi Hartono'];
        $city = ['Surabaya', 'Malang', 'Jakarta', 'Bandung', 'Denpasar', 'Makassar', 'Semarang', 'Medan', 'Yogyakarta'];
        $comp = collect([['Kafe Senja', 'Kafe', 'Malang'], ['Resto Sederhana Jaya', 'Restoran', 'Surabaya'], ['Kantor Bersama Karya', 'Perkantoran', 'Jakarta'], ['Hotel Puri Asri', 'Hotel', 'Denpasar']])->map(fn ($c) => Models\Company::create(['name' => $c[0], 'industry' => $c[1], 'city' => $c[2], 'owner_id' => $this->u['sales']->id, 'employees' => mt_rand(8, 120)]));
        $stages = Models\LifecycleStage::orderBy('position')->pluck('id')->all();
        $out = [];
        foreach ($names as $i => $n) {
            $out[] = Models\Contact::create(['name' => $n, 'phone' => '0800'.str_pad((string) (1100000 + $i * 7919), 8, '0', STR_PAD_LEFT), 'email' => $i % 3 ? null : Str::slug($n, '.').'@contoh.test', 'city' => $city[$i % count($city)], 'source' => ['whatsapp', 'instagram', 'referensi', 'formulir', 'iklan', 'shopee'][$i % 6], 'lifecycle_stage_id' => $stages[$i % 2], 'owner_id' => $i % 4 === 0 ? $this->u['sales']->id : null, 'company_id' => $i < 4 ? $comp[$i]->id : null, 'job_title' => $i < 4 ? 'Bagian pembelian' : null,
                'birthday' => $i % 5 === 0 ? Carbon::create(1985 + $i % 15, 1 + $i % 12, 5 + $i % 20) : null, 'address' => 'Jalan Contoh No. '.($i + 1), 'created_at' => now()->addHours($i * 20)]);
        }

        return $out;
    }

    /** Percakapan lampau, dijalankan ulang lewat mesin yang sama dengan pesan asli. */
    private function history(array $contacts, Carbon $now): void
    {
        $talk = [
            [['Kak, kopi Gayo 250 gram masih ada?', 'Ready kak, harganya Rp85.000. Mau digiling untuk alat apa?', 'V60 kak, 2 bungkus ya', 'Siap kak, tautan bayarnya saya kirim ya.', 'Sudah saya bayar, terima kasih'], 'Pesanan', 5],
            [['Halo, berapa lama kirim ke Medan?', 'Halo kak, ke Medan sekitar 3 sampai 6 hari.', 'Oke makasih infonya'], 'Pertanyaan produk', 5],
            [['Pesanan saya belum sampai, sudah seminggu', 'Mohon maaf kak, saya cek ke kurir dulu ya.', 'Tolong dibantu, ini mau dipakai acara', 'Paketnya tertahan di gudang transit, hari ini diantar kak.', 'Baik, saya tunggu'], 'Keluhan', 3],
            [['Minta daftar harga grosir dong', 'Harga grosir mulai 10 kg kak, potongan 15 persen. Kebutuhannya berapa per bulan?', 'Sekitar 20 kg, untuk kafe', 'Siap kak, tim sales kami buatkan penawarannya.'], 'Pertanyaan produk', 4],
            [['Kemasannya sobek waktu sampai', 'Mohon maaf kak. Boleh kirim fotonya? Kami ganti yang baru.', 'Mantap, cepat responsnya. Terima kasih'], 'Pengembalian', 4],
            [['Rekomendasi kopi untuk kopi susu?', 'Robusta Temanggung paling cocok kak, rasanya tebal.', 'Boleh, saya pesan 1 kg'], 'Pesanan', 5],
        ];
        $types = ['whatsapp', 'whatsapp', 'whatsapp', 'instagram', 'shopee', 'messenger', 'email', 'tiktokshop'];
        $agents = ['cs', 'cs2', 'cs', 'cs2', 'sales'];
        foreach (range(0, 53) as $i) {
            [$lines, $cat, $score] = $talk[$i % count($talk)];
            $k = $contacts[$i % count($contacts)];
            $type = $types[$i % count($types)];
            if (! isset($this->ch[$type]) || ($type === 'email' && ! $k->email)) {
                $type = 'whatsapp';
            }
            $day = $now->copy()->subDays(1 + (int) ((53 - $i) * 0.65));
            while ($day->copy()->timezone('Asia/Jakarta')->isSunday()) {
                $day->subDay();
            }
            Carbon::setTestNow($day->copy()->timezone('Asia/Jakarta')->setTime(8 + ($i * 5) % 9, ($i * 13) % 60)->utc());
            $agent = $this->u[$agents[$i % 5]];
            $c = null;
            foreach ($lines as $n => $t) {
                Carbon::setTestNow(now()->addSeconds($n % 2 ? 40 + ($i * 97) % 900 : 70 + ($i * 31) % 300));
                if ($n % 2 === 0) {
                    $c = $this->in($type, $k, $t);
                    if ($n === 0 && $c) {
                        Router::assign($c, $agent->id, 'otomatis');
                    }
                } elseif ($c) {
                    Outbound::send($c->fresh(['channel', 'contact']), ['body' => $t], ['user_id' => $agent->id]);
                }
            }
            if (! $c) {
                continue;
            }
            Carbon::setTestNow(now()->addMinutes(6));
            auth()->setUser($agent);
            Conversations::resolve($c->fresh(['contact', 'channel']), ['closing_category' => $cat]);
            Carbon::setTestNow(now()->addMinutes(20));
            $r = Models\SurveyResponse::where('conversation_id', $c->id)->whereNull('answered_at')->first();
            if ($r && $i % 3) {
                Surveys::answer($r, max(1, $score - ($i % 7 === 0 ? 1 : 0)), [5 => 'Cepat dan ramah', 4 => null, 3 => 'Sudah dibantu, tapi agak lama'][$score] ?? null);
            }
        }
    }

    private function in(string $type, Models\Contact $k, string $text, array $extra = []): ?Models\Conversation
    {
        $ch = $this->ch[$type];
        $phone = in_array($type, ['whatsapp'], true);
        Inbound::process($ch, [new InboundMessage(userId: $phone ? (string) $k->phone : ($type === 'email' ? (string) $k->email : $type.'-'.$k->id), externalId: 'demo-in-'.Str::uuid(), text: $text, name: $k->name, phone: $phone ? $k->phone : null, email: $type === 'email' ? $k->email : null, at: now(),
            referral: $extra['ad'] ?? null, kind: $extra['kind'] ?? ($type === 'email' ? 'email' : 'dm'), threadId: $extra['thread'] ?? null, subject: $extra['subject'] ?? null, meta: [])]);
        $id = Models\ContactIdentity::where('channel_id', $ch->id)->where('external_id', $phone ? $k->phone : ($type === 'email' ? $k->email : $type.'-'.$k->id))->first();
        if (! $id) {
            return null;
        }
        // Di kanal media sosial, sambungkan ke kontak yang sama supaya riwayatnya menyatu.
        if ($id->contact_id !== $k->id) {
            $old = $id->contact;
            Models\Conversation::where('contact_id', $old->id)->update(['contact_id' => $k->id]);
            Models\Timeline::where('contact_id', $old->id)->update(['contact_id' => $k->id]);
            $id->update(['contact_id' => $k->id]);
            $old->delete();
        }

        return Models\Conversation::where('contact_identity_id', $id->id)->latest('id')->first();
    }

    private function sales(array $contacts, Carbon $now): void
    {
        auth()->setUser($this->u['sales']);
        $p = Models\Product::orderBy('id')->get();
        $stage = Models\Stage::orderBy('position')->get();
        foreach (range(0, 27) as $i) {
            Carbon::setTestNow($now->copy()->subDays(34 - (int) ($i * 1.2))->setTime(3 + $i % 7, 15));
            $k = $contacts[($i * 5) % count($contacts)];
            $items = [['product_id' => $p[$i % 5]->id, 'qty' => 1 + $i % 3]];
            if ($i % 4 === 0) {
                $items[] = ['product_id' => $p[6]->id, 'qty' => 1];
            }
            $o = Orders::create($k->fresh(), $items, ['source' => ['whatsapp', 'toko', 'instagram', 'shopee'][$i % 4], 'shipping_cost' => 15000, 'ship_name' => $k->name, 'ship_phone' => $k->phone, 'ship_address' => $k->address, 'ship_city' => $k->city, 'courier' => 'JNE', 'courier_service' => 'REG']);
            if ($i < 25) {
                Orders::markPaid($o);
                $o->payments()->create(['provider' => 'manual', 'reference' => $o->number.'-DEMO', 'amount' => $o->total, 'status' => 'paid', 'paid_at' => now(), 'is_simulated' => true]);
            }
            if ($i < 22) {
                Carbon::setTestNow(now()->addHours(5));
                $o->update(['awb' => 'DEMO'.str_pad((string) (77120 + $i), 8, '0', STR_PAD_LEFT)]);
                Orders::setStatus($o->fresh(['items', 'contact', 'conversation']), 'shipped');
            }
            if ($i < 18) {
                Carbon::setTestNow(now()->addDays(3));
                Orders::setStatus($o->fresh(['items', 'contact', 'conversation']), 'completed');
            }
        }
        foreach ([['Pasokan rutin Kafe Senja', 0, 18500000, 3, 12], ['Kopi kantor Bersama Karya', 2, 7200000, 2, 20], ['Welcome drink Hotel Puri Asri', 3, 32000000, 1, 30], ['Menu baru Resto Sederhana', 1, 9600000, 2, 9], ['Reseller Malang', 8, 4500000, 0, 25], ['Souvenir pernikahan', 12, 3800000, 1, 6], ['Stan bazar kampus', 14, 2100000, 0, 14], ['Kedai baru di Bandung', 16, 15000000, 3, 18]] as $i => [$t, $ci, $v, $st, $close]) {
            Carbon::setTestNow($now->copy()->subDays(20 - $i * 2));
            $k = $contacts[$ci];
            $d = Deals::create(['title' => $t, 'value' => $v, 'contact_id' => $k->id, 'company_id' => $k->company_id, 'owner_id' => $this->u['sales']->id, 'source' => $k->source, 'expected_close_at' => $now->copy()->addDays($close)->toDateString()]);
            Carbon::setTestNow(now()->addDays(1));
            if ($st) {
                Deals::move($d, $stage[$st]->id, true);
            }
            if ($i < 4) {
                Models\Note::create(['notable_type' => 'deal', 'notable_id' => $d->id, 'user_id' => $this->u['sales']->id, 'body' => 'Minta contoh 3 jenis kopi sebelum memutuskan.']);
            }
        }
        foreach ([['Kopi acara kantor', 5, 5200000, true, null, 6], ['Pasokan Kafe Teras', 7, 12800000, true, null, 12], ['Hampers akhir tahun', 9, 8400000, true, null, 3], ['Franchise kedai', 11, 25000000, false, 'Harga terlalu tinggi', 8], ['Kopi minimarket', 13, 6400000, false, 'Tidak ada kabar', 15]] as [$t, $ci, $v, $won, $why, $ago]) {
            Carbon::setTestNow($now->copy()->subDays($ago + 9));
            $d = Deals::create(['title' => $t, 'value' => $v, 'contact_id' => $contacts[$ci]->id, 'owner_id' => $this->u['sales']->id, 'source' => $contacts[$ci]->source]);
            Carbon::setTestNow($now->copy()->subDays($ago));
            Deals::close($d->fresh(['contact']), $won, $why);
        }
        Models\Target::create(['user_id' => $this->u['sales']->id, 'metric' => 'won_value', 'period' => $now->copy()->timezone('Asia/Jakarta')->format('Y-m'), 'value' => 40000000, 'commission_rate' => 2]);
    }

    private function campaign(Carbon $now): void
    {
        Carbon::setTestNow($now->copy()->subDays(9)->setTime(3, 0));
        $wa = $this->ch['whatsapp'];
        $camp = Models\Campaign::create(['name' => 'Promo akhir tahun', 'user_id' => $this->u['owner']->id, 'channel_id' => $wa->id, 'message_template_id' => Models\MessageTemplate::where('name', 'promo_akhir_tahun')->value('id'), 'audience' => 'all', 'variables' => ['{{nama_depan}}'], 'per_minute' => 600, 'status' => 'draft', 'link_url' => null]);
        Campaigns::launch($camp);
        for ($i = 0; $i < 5 && $camp->fresh()->status !== 'done'; $i++) {
            Campaigns::run();
            Carbon::setTestNow(now()->addMinute());
        }
        foreach ($camp->recipients()->with('message')->get() as $i => $r) {
            if ($i % 5 !== 4 && $r->message) {
                $r->message->update(['status' => 'read', 'read_at' => now()]);
                $r->update(['status' => 'read'] + ($i % 3 === 0 ? ['clicked_at' => now()] : []) + ($i % 6 === 0 ? ['replied_at' => now()] : []));
            }
        }
    }

    /** Percakapan yang masih menunggu saat demo dibuka. */
    private function live(Carbon $now): void
    {
        auth()->logout();
        $mk = fn (string $n, string $phone, string $city = 'Surabaya') => Models\Contact::firstOrCreate(['name' => $n], ['phone' => $phone, 'city' => $city, 'source' => 'whatsapp', 'lifecycle_stage_id' => Models\LifecycleStage::orderBy('position')->value('id')]);
        $go = function (int $min) use ($now) {
            Carbon::setTestNow($now->copy()->subMinutes($min));
        };
        Models\Conversation::where('status', '!=', 'resolved')->update(['status' => 'resolved', 'resolved_at' => $now->copy()->subHours(7)]);
        $go(55);
        $a = $this->in('whatsapp', $mk('Sari Wulandari', '08001100000'), 'Kak, pesanan saya yang kemarin sudah dikirim belum? Nomor resinya belum ada');
        Router::assign($a, $this->u['cs']->id, 'otomatis');
        $go(38);
        $b = $this->in('instagram', $mk('Bintang Aditya', '08005551001', 'Bandung'), 'Halo, harga grosir untuk 30 kg berapa ya?', ['ad' => ['source' => 'ad', 'ad_id' => 'demo-ad-1', 'headline' => 'Promo reseller akhir tahun', 'click_id' => 'demo-klik']]);
        $go(30);
        $c = $this->in('instagram', $mk('Kezia Tan', '08005551002', 'Jakarta'), 'Harga berapa kak? Bisa kirim ke Jakarta Barat?', ['kind' => 'comment', 'thread' => 'post-1', 'subject' => 'Foto: Kintamani panen baru']);
        $go(24);
        $d = $this->in('whatsapp', $mk('Hendra Gunawan', '08001187109', 'Medan'), 'Saya kecewa, paketnya sampai tapi bungkusnya sobek dan kopinya tumpah');
        $go(22);
        $d && Outbound::send($d->fresh(['channel', 'contact']), ['body' => 'Mohon maaf kak Hendra. Boleh kirim foto kemasannya? Kami ganti yang baru dan ongkirnya kami tanggung.'], ['user_id' => $this->u['cs2']->id]);
        $go(9);
        $this->in('whatsapp', $mk('Hendra Gunawan', '08001187109'), 'Ini saya kirim fotonya ya. Tolong secepatnya karena mau dipakai akhir pekan');
        if ($d) {
            Tickets::create(['subject' => 'Kemasan sobek saat pengiriman', 'description' => 'Pelanggan minta penggantian sebelum akhir pekan.', 'category' => 'Pengembalian', 'priority' => 'high', 'contact_id' => $d->contact_id, 'conversation_id' => $d->id, 'assignee_id' => $this->u['cs2']->id, 'source' => 'chat']);
        }
        $go(16);
        $this->in('telegram', $mk('Gilang Ramadhan', '08005551003', 'Yogyakarta'), 'Halo');
        $go(15);
        $this->in('telegram', $mk('Gilang Ramadhan', '08005551003'), 'Berapa lama pengiriman ke Papua?');
        $go(12);
        $e = $this->in('email', tap($mk('Ratih Kusuma', '08005551004', 'Semarang'))->update(['email' => 'ratih@contoh.test']), "Selamat siang,\n\nKami dari panitia seminar membutuhkan kopi untuk 150 orang pada 16 Januari. Mohon dikirim penawaran harganya.\n\nTerima kasih,\nRatih", ['subject' => 'Permintaan penawaran kopi seminar']);
        $e && Router::assign($e, $this->u['sales']->id, 'otomatis');
        $go(7);
        $this->in('shopee', $mk('Oki Permana', '08005551005'), 'Kak ini gilingannya bisa untuk french press?');
        $go(4);
        $m = $this->in('whatsapp', $mk('Mega Puspita', '08005551006', 'Malang'), 'menu');
        $go(2);
        $w = $this->in('whatsapp', $mk('Andi Pratama', '08001107919', 'Malang'), 'Halo kak, bisa pesan Gayo 3 bungkus lagi? Yang kemarin enak');
        $w && Router::assign($w, $this->u['cs']->id, 'otomatis');
    }

    private function extras(array $contacts, Carbon $now): void
    {
        foreach ([['Kirim contoh kopi ke Kafe Senja', 'todo', 3, 0], ['Telepon Hotel Puri Asri', 'call', 5, 3], ['Rapat stok mingguan', 'meeting', 26, null], ['Follow up penawaran kantor', 'wa', -4, 2], ['Kunjungan ke Resto Sederhana', 'visit', 50, 1]] as [$t, $ty, $h, $ci]) {
            Models\Task::create(['title' => $t, 'type' => $ty, 'user_id' => $this->u['sales']->id, 'created_by' => $this->u['sales']->id, 'due_at' => $now->copy()->addHours($h), 'contact_id' => $ci === null ? null : $contacts[$ci]->id, 'remind_minutes' => 30]);
        }
        Models\Task::create(['title' => 'Cek stok Kintamani yang menipis', 'user_id' => $this->u['owner']->id, 'due_at' => $now->copy()->addHours(2), 'priority' => 'high']);
        foreach ([['Resi tidak bisa dilacak', 'Pertanyaan', 'normal', 4, 'progress'], ['Minta faktur pajak', 'Pembayaran', 'low', 6, 'waiting'], ['Salah kirim varian', 'Pengembalian', 'high', 10, 'resolved'], ['Poin belum masuk', 'Teknis', 'normal', 15, 'open']] as [$s, $c, $p, $ci, $st]) {
            Carbon::setTestNow($now->copy()->subHours(mt_rand(5, 60)));
            $t = Tickets::create(['subject' => $s, 'category' => $c, 'priority' => $p, 'contact_id' => $contacts[$ci]->id, 'assignee_id' => $this->u[$ci % 2 ? 'cs2' : 'cs']->id, 'description' => 'Dilaporkan pelanggan lewat chat.']);
            Tickets::setStatus($t, $st);
        }
        Carbon::setTestNow($now);
        Models\Segment::create(['name' => 'Pembeli yang sudah lama tidak belanja', 'match' => 'all', 'rules' => [['field' => 'orders_count', 'op' => 'gte', 'value' => 1], ['field' => 'last_order_at', 'op' => 'older', 'value' => 20]]]);
        Models\Segment::create(['name' => 'Calon grosir', 'match' => 'any', 'rules' => [['field' => 'tag', 'op' => 'is', 'value' => 'Grosir'], ['field' => 'tag', 'op' => 'is', 'value' => 'Calon reseller']]]);
        $deal = Models\Deal::where('title', 'Kopi kantor Bersama Karya')->first();
        $q = Models\Quote::create(['number' => 'QUO-00001', 'token' => Str::random(32), 'contact_id' => $deal->contact_id, 'deal_id' => $deal->id, 'user_id' => $this->u['sales']->id, 'title' => 'Penawaran kopi kantor 3 bulan', 'intro' => 'Terima kasih atas waktunya. Berikut penawaran kami untuk kebutuhan kopi kantor.', 'terms' => 'Pembayaran 50 persen di depan. Pengiriman setiap minggu pertama.', 'tax_rate' => 11, 'status' => 'sent', 'sent_at' => $now, 'valid_until' => $now->copy()->addDays(14)]);
        $q->items()->createMany([['name' => 'Robusta Temanggung 1 kg', 'qty' => 30, 'price' => 128000], ['name' => 'Drip bag campuran isi 10', 'qty' => 36, 'price' => 60000]]);
        $q->recalculate();
        $svc = Models\Service::orderBy('id')->get();
        foreach ([1, 2, 3] as $n => $d) {
            $day = $now->copy()->timezone('Asia/Jakarta')->addDays($d);
            $s = $svc[$n % 2];
            if ($slot = Bookings::slots($s, $day->toDateString())[$n] ?? null) {
                Bookings::create($s, $day->toDateString().' '.$slot, $contacts[$n * 3]);
            }
        }
        $this->phone($contacts, $now);
        $this->goods();
        Models\Visit::create(['user_id' => $this->u['sales']->id, 'contact_id' => $contacts[1]->id, 'purpose' => 'Antar contoh kopi', 'planned_at' => $now->copy()->addDays(1)]);
        Models\Visit::create(['user_id' => $this->u['owner']->id, 'contact_id' => $contacts[2]->id, 'purpose' => 'Tinjau tempat', 'planned_at' => $now->copy()->subHour(), 'checked_in_at' => $now->copy()->subMinutes(20), 'client_uuid' => (string) \Illuminate\Support\Str::uuid()]);
        foreach (Models\Conversation::where('status', 'resolved')->whereNotNull('last_inbound_at')->latest('id')->limit(12)->get() as $c) {
            \App\Ai\Assist::review($c);
        }
        Models\AdCost::create(['ad_id' => 'demo-ad-1', 'name' => 'Promo reseller akhir tahun', 'period' => $now->copy()->timezone('Asia/Jakarta')->format('Y-m'), 'cost' => 750000]);
        Models\CustomReport::create(['name' => 'Deal per sumber', 'user_id' => $this->u['owner']->id, 'config' => ['source' => 'deals', 'group' => 'source', 'metric' => 'sum:value', 'range' => '90d']]);
    }

    /** Variasi, gudang, carousel, formulir, dan grup WhatsApp untuk dicoba. */
    private function goods(): void
    {
        $kaos = Models\Product::create(['sku' => 'KAOS', 'name' => 'Kaos Kopi Nusa', 'category' => 'Merchandise', 'price' => 95000, 'cost' => 52000, 'weight' => 220, 'description' => 'Kaos katun 24s, sablon depan.', 'stock' => 0]);
        $a = Models\Warehouse::create(['name' => 'Gudang Bandung', 'city' => 'Bandung', 'address' => 'Jl. Contoh No. 10', 'phone' => '0220000001', 'is_main' => true]);
        $b = Models\Warehouse::create(['name' => 'Gudang Surabaya', 'city' => 'Surabaya', 'address' => 'Jl. Contoh No. 25', 'phone' => '0310000002']);
        foreach (['M / Hitam' => 14, 'L / Hitam' => 9, 'XL / Hitam' => 3, 'M / Krem' => 11, 'L / Krem' => 0] as $n => $q) {
            $v = $kaos->variants()->create(['workspace_id' => $kaos->workspace_id, 'name' => $n, 'sku' => 'KAOS-'.strtoupper(substr(str_replace([' ', '/'], '', $n), 0, 4)), 'price' => str_starts_with($n, 'XL') ? 105000 : 95000, 'stock' => 0, 'position' => $kaos->variants()->count()]);
            \App\Services\Stock::move($kaos, $v, $q, 'in', $a->id, null, 'Stok awal');
        }
        \App\Services\Stock::adopt($a);
        foreach (Models\Product::whereNotNull('stock')->whereDoesntHave('variants')->orderBy('id')->limit(4)->get() as $p) {
            if ($p->stock >= 10) {
                \App\Services\Stock::transfer($p, null, $a->id, $b->id, intdiv($p->stock, 3));
            }
        }
        foreach ([['Kopi kantor bulanan', 'month', 1, [['Gayo Arabika 250 g', 6, 85000]], -40], ['Sewa mesin kopi', 'month', 1, [['Sewa mesin espresso', 1, 1250000]], -12], ['Isi ulang mingguan', 'week', 2, [['Robusta Temanggung 1 kg', 2, 135000]], 5]] as $i => [$n, $u, $e, $it, $day]) {
            $items = array_map(fn ($x) => ['product_id' => null, 'name' => $x[0], 'qty' => $x[1], 'price' => $x[2]], $it);
            $start = now(tz())->addDays($day);
            $l = Models\Subscription::create(['contact_id' => Models\Contact::where('is_group', false)->orderBy('id')->skip($i + 2)->value('id'), 'name' => $n, 'items' => $items, 'amount' => \App\Services\Subscriptions::total($items), 'unit' => $u, 'every' => $e, 'starts_on' => $start->toDateString(), 'next_on' => $start->toDateString()]);
            $k = 0;
            while (\App\Services\Subscriptions::dateOf($l, $k)->lte(now(tz())->startOfDay())) {
                $o = \App\Services\Orders::create($l->contact, $items, ['trusted' => true, 'loose' => true, 'source' => 'langganan', 'subscription_id' => $l->id]);
                $k === 0 && \App\Services\Orders::markPaid($o);
                $k++;
            }
            $l->update(['cycles' => $k, 'next_on' => \App\Services\Subscriptions::dateOf($l, $k)]);
        }
        foreach ([['Paket Rintis', 99000, ['members' => 3, 'channels' => 2, 'contacts' => 1000, 'broadcast' => 1000]], ['Paket Tumbuh', 299000, ['members' => 10, 'channels' => 6, 'contacts' => 10000, 'broadcast' => 20000]], ['Paket Besar', 899000, ['members' => null, 'channels' => null, 'contacts' => null, 'broadcast' => null]]] as [$n, $p, $lim]) {
            Models\Plan::firstOrCreate(['name' => $n], ['price' => $p, 'limits' => $lim]);
        }
        foreach (Models\Visit::whereNull('checked_in_at')->with('contact')->get() as $i => $v) {
            $v->contact?->update(['lat' => -6.9147 + ($i % 3 - 1) * 0.021, 'lng' => 107.6098 + ($i * 7 % 5 - 2) * 0.017]);
        }
        if ($d = Models\Deal::where('status', 'won')->latest('closed_at')->first()) {
            \App\Services\Deals::split($d, [['user_id' => $d->owner_id, 'percent' => 70], ['user_id' => $this->u['supervisor']->id === $d->owner_id ? $this->u['cs']->id : $this->u['supervisor']->id, 'percent' => 30]]);
        }
        \App\Support\Tenant::get()->putSettings(['sales.commission_rate' => 2]);
        \App\Support\Tenant::get()->putSettings(['community.on' => true, 'community.moderate' => true]);
        $b = fn (string $t, array $x = []) => ['type' => $t, 'data' => $x + \App\Support\PageBlocks::all()[$t][4]];
        $kopi = Models\Product::where('category', 'Biji kopi')->where('is_active', true)->limit(4)->pluck('id')->all();
        Models\SitePage::create(['type' => 'landing', 'name' => 'Kopi untuk kantor', 'title' => 'Kopi segar untuk kantor Anda', 'description' => 'Langganan biji kopi untuk kantor, dikirim tiap bulan.', 'slug' => 'kopi-kantor', 'is_published' => true, 'theme' => ['color' => \App\Support\Tenant::get()->color], 'blocks' => \App\Support\PageBlocks::clean([
            $b('hero', ['title' => 'Kopi segar untuk kantor Anda', 'text' => 'Biji kopi sangrai baru, dikirim tiap bulan. Mesin bisa disewa sekalian.', 'button' => 'Minta penawaran']),
            $b('columns', ['title' => 'Cara kerjanya', 'items' => [['title' => 'Pilih kopi', 'text' => 'Kami kirim tiga contoh untuk dicoba tim Anda.'], ['title' => 'Atur jadwal', 'text' => 'Tentukan jumlah dan tanggal kirim tiap bulan.'], ['title' => 'Tinggal seduh', 'text' => 'Tagihan dan pengiriman berjalan sendiri.']]]),
            $b('products', ['title' => 'Pilihan biji kopi', 'ids' => $kopi]), $b('faq', ['items' => [['title' => 'Berapa pesanan paling sedikit?', 'text' => 'Dua kilogram per bulan.'], ['title' => 'Bisa berhenti kapan saja?', 'text' => 'Bisa. Beri tahu kami sebelum tanggal tagihan berikutnya.']]]),
            $b('form', ['title' => 'Ceritakan kebutuhan kantor Anda', 'form' => Models\LeadForm::value('id')])], 'landing')]);
        $home = Models\SitePage::create(['type' => 'landing', 'name' => 'Beranda', 'title' => 'Toko Kopi Nusa', 'description' => 'Biji kopi Nusantara, disangrai tiap minggu di Bandung.', 'slug' => 'beranda', 'is_published' => true, 'theme' => ['color' => \App\Support\Tenant::get()->color], 'blocks' => \App\Support\PageBlocks::clean([
            $b('hero', ['title' => 'Kopi Nusantara, disangrai tiap minggu', 'text' => 'Dari petani Gayo, Toraja, dan Kintamani, sampai ke cangkir Anda.', 'button' => 'Belanja kopi', 'url' => '#produk']), $b('products', ['title' => 'Paling dicari', 'ids' => $kopi]), $b('posts', ['title' => 'Belajar kopi']), $b('map', ['title' => 'Mampir ke kedai', 'address' => 'Jalan Braga, Bandung', 'text' => "Setiap hari\n08.00 sampai 21.00"])], 'landing')]);
        $about = Models\SitePage::create(['type' => 'landing', 'name' => 'Tentang kami', 'title' => 'Tentang Toko Kopi Nusa', 'slug' => 'tentang', 'is_published' => true, 'theme' => ['color' => \App\Support\Tenant::get()->color], 'blocks' => \App\Support\PageBlocks::clean([$b('hero', ['title' => 'Berawal dari satu mesin sangrai', 'text' => 'Kami membeli langsung dari petani sejak 2016.', 'button' => '', 'url' => '']), $b('text', ['body' => 'Setiap biji kopi kami beli dengan harga yang disepakati bersama petani, lalu disangrai dalam jumlah kecil supaya selalu segar.'])], 'landing')]);
        foreach ([['Cara menyeduh V60 yang rasanya konsisten', 'Seduh manual', 3, "Kunci rasa yang konsisten ada di tiga hal: takaran, suhu, dan waktu.\n\n## Takaran\n\nPakai 15 gram kopi untuk 240 mililiter air.\n\n## Suhu\n\nAir 90 sampai 93 derajat cocok untuk sangrai sedang."], ['Bedanya kopi Gayo, Toraja, dan Kintamani', 'Mengenal kopi', 10, "Ketiganya arabika, tetapi rasanya jauh berbeda.\n\n- **Gayo:** tebal dan beraroma rempah.\n- **Toraja:** cokelat dan karamel.\n- **Kintamani:** segar seperti jeruk."], ['Berapa lama biji kopi tetap segar?', 'Mengenal kopi', 24, 'Simpan di wadah tertutup, jauh dari cahaya dan panas. Rasa terbaiknya ada di minggu kedua sampai keenam setelah disangrai.']] as [$t, $c, $ago, $isi]) {
            Models\SitePage::create(['type' => 'post', 'name' => $t, 'title' => $t, 'slug' => \Illuminate\Support\Str::slug($t), 'category' => $c, 'is_published' => true, 'published_at' => now()->subDays($ago), 'theme' => ['color' => \App\Support\Tenant::get()->color], 'blocks' => \App\Support\PageBlocks::clean([$b('text', ['body' => $isi])], 'post')]);
        }
        \App\Support\Tenant::get()->putSettings(['site' => ['on' => true, 'home' => $home->id, 'blog_title' => 'Belajar kopi', 'footer' => "Jalan Braga, Bandung\nBuka setiap hari, 08.00 sampai 21.00", 'cta_label' => 'Belanja', 'cta_url' => route('public.store', \App\Support\Tenant::get()->slug), 'socials' => [], 'menu' => [['label' => 'Beranda', 'to' => 'home', 'items' => []], ['label' => 'Tentang', 'to' => 'page:'.$about->id, 'items' => []], ['label' => 'Layanan', 'to' => '', 'items' => [['label' => 'Kopi untuk kantor', 'to' => 'page:'.Models\SitePage::where('slug', 'kopi-kantor')->value('id')], ['label' => 'Kelas seduh', 'to' => 'courses'], ['label' => 'Booking meja', 'to' => 'booking']]], ['label' => 'Blog', 'to' => 'blog', 'items' => []]]]]);
        Models\SitePage::create(['type' => 'email', 'name' => 'Kabar kopi bulanan', 'theme' => ['color' => \App\Support\Tenant::get()->color], 'blocks' => \App\Support\PageBlocks::clean([$b('hero', ['title' => 'Halo {{nama_depan}}, ada kopi baru', 'text' => 'Panen Gayo tahun ini sudah selesai disangrai.', 'button' => 'Lihat kopinya', 'url' => '{{link}}', 'tone' => 'brand']), $b('products', ['title' => 'Paling dicari bulan ini', 'ids' => $kopi]), $b('text', ['body' => "Sampai jumpa di kedai.\n\nSalam,\n**{{bisnis}}**"])], 'email')]);
        $k = Models\Contact::where('is_group', false)->orderBy('id')->limit(4)->get();
        $t = Models\ForumTopic::create(['title' => 'Suhu air berapa untuk V60?', 'body' => 'Saya pakai Gayo sangrai sedang. Kadang rasanya terlalu asam.', 'category' => 'Tanya jawab', 'author' => $k[0]->name, 'contact_id' => $k[0]->id, 'status' => 'open', 'views' => 84, 'likes' => 6]);
        Models\ForumPost::create(['forum_topic_id' => $t->id, 'author' => $k[1]->name, 'contact_id' => $k[1]->id, 'body' => 'Saya biasa 90 derajat, gilingannya sedikit lebih halus.', 'status' => 'open', 'likes' => 2]);
        $p = Models\ForumPost::create(['forum_topic_id' => $t->id, 'author' => $this->u['cs']->name, 'user_id' => $this->u['cs']->id, 'body' => "Untuk Gayo sangrai sedang, coba 92 derajat dengan rasio 1 banding 15.\nBila masih asam, haluskan gilingannya sedikit.", 'status' => 'open', 'likes' => 9]);
        $t->update(['answer_id' => $p->id]);
        $t->recount();
        Models\ForumTopic::create(['title' => 'Boleh titip saran kemasan?', 'body' => 'Kemasannya bagus, tetapi sulit ditutup lagi setelah dibuka.', 'category' => 'Saran', 'author' => $k[2]->name, 'contact_id' => $k[2]->id, 'status' => 'pending', 'last_at' => $k[2]->created_at]);
        $c = Models\Course::create(['title' => 'Seduh kopi manual untuk pemula', 'slug' => 'seduh-manual', 'description' => "Belajar menyeduh V60 dari nol dengan alat sederhana.\nCocok untuk yang baru mulai di rumah.", 'price' => 149000, 'is_published' => true]);
        foreach ([['Dasar', 'Mengenal biji dan sangrai', "Tiga hal yang menentukan rasa:\n\n- asal biji\n- tingkat sangrai\n- umur sangrai", true], ['Dasar', 'Gilingan dan rasio', 'Mulai dari **15 gram kopi** dan **225 gram air**. Gilingannya seukuran garam kasar.', false], ['Praktik', 'Menyeduh V60 langkah demi langkah', "1. Bilas saringan dengan air panas.\n2. Tuang 45 gram air, tunggu 40 detik.\n3. Tuang sisanya pelan-pelan sampai 225 gram.", false], ['Praktik', 'Memperbaiki rasa', 'Terlalu asam: haluskan gilingan. Terlalu pahit: kasarkan gilingan.', false]] as $i => [$s, $n, $x, $free]) {
            $c->lessons()->create(['workspace_id' => $c->workspace_id, 'section' => $s, 'title' => $n, 'body' => $x, 'is_free' => $free, 'position' => $i]);
        }
        $e = $c->enrollments()->create(['workspace_id' => $c->workspace_id, 'contact_id' => $k[3]->id, 'name' => $k[3]->name, 'token' => \Illuminate\Support\Str::random(40), 'status' => 'active', 'done' => $c->lessons()->limit(2)->pluck('id')->all()]);
        $f = Models\WaForm::create(['channel_id' => $this->ch['whatsapp']->id, 'name' => 'Pesan kopi kantor', 'category' => 'LEAD_GENERATION', 'title' => 'Kopi untuk kantor', 'intro' => 'Kami siapkan penawaran sesuai kebutuhan kantor Anda.', 'body' => 'Halo {{nama_depan}}, isi kebutuhan kantor Anda di sini ya.', 'cta' => 'Isi kebutuhan', 'done_text' => 'Terima kasih {{nama_depan}}, tim kami segera mengirim penawaran.', 'settings' => ['tag' => 'Kantor'], 'fields' => [
            ['key' => 'nama', 'label' => 'Nama Anda', 'type' => 'text', 'required' => true, 'page' => 1, 'save_to' => 'nama', 'options' => ''], ['key' => 'kota', 'label' => 'Kota', 'type' => 'text', 'required' => true, 'page' => 1, 'save_to' => 'kota', 'options' => ''],
            ['key' => 'karyawan', 'label' => 'Jumlah karyawan', 'type' => 'select', 'required' => true, 'page' => 2, 'save_to' => null, 'options' => 'Kurang dari 20, 20 sampai 50, Lebih dari 50'], ['key' => 'mulai', 'label' => 'Mulai kapan', 'type' => 'date', 'required' => false, 'page' => 2, 'save_to' => null, 'options' => '']]]);
        \App\Omni\WaForms::publish($f);
        \App\Omni\WaGroups::create($this->ch['whatsapp'], 'Reseller Kopi Nusa', 'Info stok dan harga untuk reseller', true);
    }

    /** Call center latihan: antrean, menu suara, nomor, dan riwayat telepon. */
    private function phone(array $contacts, Carbon $now): void
    {
        $sales = Models\CallQueue::create(['name' => 'Penjualan', 'team_id' => Models\Team::where('name', 'like', '%Sales%')->orWhere('name', 'like', '%jual%')->value('id'), 'greeting' => 'Terima kasih, Anda segera terhubung dengan tim penjualan.']);
        $cs = Models\CallQueue::create(['name' => 'Layanan pelanggan', 'strategy' => 'all', 'greeting' => 'Mohon tunggu, petugas kami segera membantu Anda.']);
        $menu = Models\CallMenu::create(['name' => 'Menu utama', 'greeting' => 'Terima kasih sudah menelepon '.Models\Workspace::find(\App\Support\Tenant::id())->name.'. Tekan 1 untuk pesanan dan harga. Tekan 2 untuk keluhan. Tekan 3 untuk bertanya kepada asisten AI. Tekan 0 untuk meninggalkan pesan.', 'fallback' => 'queue:'.$cs->id, 'options' => [
            ['digit' => '1', 'label' => 'Pesanan dan harga', 'target' => 'queue:'.$sales->id], ['digit' => '2', 'label' => 'Keluhan', 'target' => 'queue:'.$cs->id],
            ['digit' => '3', 'label' => 'Asisten AI', 'target' => 'ai:'.Models\AiAgent::orderBy('id')->value('id')], ['digit' => '0', 'label' => 'Pesan suara', 'target' => 'voicemail']]]);
        \App\Support\Tenant::get()->putSettings(['voice.entry' => 'menu:'.$menu->id, 'voice.wa_queue' => $cs->id, 'voice.ai_queue' => $cs->id]);
        Models\CallNumber::create(['number' => '+622100001234', 'name' => 'Nomor kantor latihan', 'entry' => 'menu:'.$menu->id]);
        foreach ([['Tawarkan paket akhir tahun', 'agent', "Halo {{nama}}, saya dari {{bisnis}}. Kami punya paket akhir tahun, boleh saya jelaskan sebentar?"], ['Pengingat ambil pesanan', 'blast', 'Halo {{nama}}, pesanan Anda di {{bisnis}} sudah siap diambil.']] as [$n, $t, $x]) {
            $d = Models\Dialer::create(['name' => $n, 'type' => $t, 'status' => $t === 'agent' ? 'running' : 'draft', 'script' => $x, 'queue_id' => $cs->id, 'user_id' => $this->u['sales']->id]);
            foreach (array_slice($contacts, $t === 'agent' ? 0 : 12, 10) as $k) {
                $d->targets()->create(['workspace_id' => $d->workspace_id, 'contact_id' => $k->id]);
            }
        }
        foreach (range(0, 33) as $i) {
            $k = $contacts[($i * 5) % count($contacts)];
            $in = $i % 3 !== 0;
            $miss = $i % 7 === 3;
            $at = $now->copy()->subDays(intdiv($i, 3))->subMinutes(35 + ($i * 47) % 380);
            $wait = $in ? 4 + ($i * 13) % 45 : 0;
            $talk = $miss ? 0 : 60 + ($i * 97) % 420;
            $u = $this->u[$i % 3 === 0 ? 'sales' : ($i % 2 ? 'cs' : 'cs2')];
            $c = Models\Call::create(['contact_id' => $k->id, 'phone' => $k->phone, 'user_id' => $miss && $in ? null : $u->id, 'direction' => $in ? 'in' : 'out', 'provider' => 'demo', 'is_simulated' => true, 'kind' => $i % 8 === 1 ? 'whatsapp' : 'phone', 'queue_id' => $in ? ($i % 2 ? $cs->id : $sales->id) : null,
                'status' => $miss ? 'no-answer' : 'completed', 'duration' => $talk, 'wait_seconds' => $wait, 'queued_at' => $in ? $at : null, 'answered_at' => $miss ? null : $at->copy()->addSeconds($wait), 'ended_at' => $at->copy()->addSeconds($wait + $talk),
                'outcome' => $miss ? ($in ? null : 'Tidak diangkat') : ['Tertarik', 'Minta dihubungi lagi', 'Selesai', 'Tidak tertarik'][$i % 4], 'voicemail_url' => $miss && $in && $i % 2 ? 'latihan:pesan' : null,
                'path' => array_values(array_filter([['at' => $at->toIso8601String(), 'text' => $in ? 'Telepon masuk ke +622100001234' : 'Menelepon '.$k->name], $in ? ['at' => $at->toIso8601String(), 'text' => 'Masuk antrean '.($i % 2 ? $cs->name : $sales->name)] : null, $miss ? null : ['at' => $at->copy()->addSeconds($wait)->toIso8601String(), 'text' => $in ? 'Diterima '.$u->name : 'Diangkat pelanggan']]))]);
            Models\Call::whereKey($c->id)->update(['created_at' => $at, 'updated_at' => $at]);
            if (! $miss) {
                $c->legs()->create(['workspace_id' => $c->workspace_id, 'user_id' => $u->id, 'label' => $u->name, 'status' => 'left', 'joined_at' => $at->copy()->addSeconds($wait), 'left_at' => $at->copy()->addSeconds($wait + $talk)]);
            }
        }
    }
}
