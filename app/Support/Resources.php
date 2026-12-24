<?php

namespace App\Support;

use App\Models as M;
use App\Services\EventBus;
use App\Services\Surveys;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/**
 * Data pendukung yang bentuk halamannya sama: tabel, formulir tambah, ubah, hapus.
 * Kolom isian: [nama, label, jenis, aturan, tambahan]. Jenis: text, textarea, number, select, color, check, date, url, checks, actions, steps.
 */
class Resources
{
    public static function get(string $key): ?array
    {
        $f = 'r_'.str_replace('-', '_', $key);

        return method_exists(self::class, $f) ? self::$f() + ['can' => 'settings.manage', 'order' => 'id', 'sub' => null, 'back' => 'settings.index', 'icon' => 'list'] : null;
    }

    private static function people(string $empty = 'Belum dipilih'): array
    {
        return ['' => $empty] + Tenant::get()->activeUsers()->pluck('name', 'users.id')->all();
    }

    private static function member()
    {
        return Rule::exists('workspace_user', 'user_id')->where('workspace_id', Tenant::id());
    }

    private static function own(string $t)
    {
        return Rule::exists($t, 'id')->where('workspace_id', Tenant::id());
    }

    private static function yn(bool $v): string
    {
        return $v ? 'Aktif' : 'Mati';
    }

    private static function r_label(): array
    {
        return ['model' => M\Tag::class, 'title' => 'Label', 'one' => 'label', 'order' => 'name', 'icon' => 'tag', 'sub' => 'Dipakai di kontak, percakapan, deal, dan tiket.',
            'cols' => ['Label' => fn ($r) => ['tag' => $r], 'Kontak' => fn ($r) => angka($r->contacts()->count())],
            'fields' => [['name', 'Nama', 'text', 'required|max:60'], ['color', 'Warna', 'color', 'required']]];
    }

    private static function r_kolom(): array
    {
        return ['model' => M\CustomField::class, 'title' => 'Kolom kustom', 'one' => 'kolom', 'order' => 'position', 'icon' => 'table-properties', 'sub' => 'Tambahkan data yang khas untuk bisnis Anda.',
            'cols' => ['Nama' => fn ($r) => $r->label, 'Untuk' => fn ($r) => ['contact' => 'Kontak', 'company' => 'Perusahaan', 'deal' => 'Deal', 'ticket' => 'Tiket'][$r->entity] ?? $r->entity, 'Jenis' => fn ($r) => ['text' => 'Teks', 'number' => 'Angka', 'date' => 'Tanggal', 'select' => 'Pilihan', 'checkbox' => 'Ya atau tidak'][$r->type] ?? $r->type, 'Kunci' => fn ($r) => $r->key],
            'fields' => [['label', 'Nama kolom', 'text', 'required|max:60'], ['entity', 'Untuk', 'select', 'required|in:contact,company,deal,ticket', ['options' => ['contact' => 'Kontak', 'company' => 'Perusahaan', 'deal' => 'Deal', 'ticket' => 'Tiket']]], ['type', 'Jenis', 'select', 'required|in:text,number,date,select,checkbox', ['options' => ['text' => 'Teks', 'number' => 'Angka', 'date' => 'Tanggal', 'select' => 'Pilihan', 'checkbox' => 'Ya atau tidak']]], ['options', 'Pilihan', 'textarea', 'nullable|max:2000', ['hint' => 'Satu pilihan per baris. Hanya untuk jenis Pilihan.']], ['is_required', 'Wajib diisi', 'check', 'boolean'], ['position', 'Urutan', 'number', 'nullable|integer|min:0']],
            'before' => function (array $d, $r) {
                if (! $r->exists) {
                    $k = Str::slug($d['label'], '_') ?: 'kolom';
                    $d['key'] = M\CustomField::where('entity', $d['entity'])->where('key', $k)->exists() ? $k.'_'.Str::lower(Str::random(3)) : $k;
                }

                return $d;
            }];
    }

    private static function r_tahap(): array
    {
        return ['model' => M\LifecycleStage::class, 'title' => 'Tahap pelanggan', 'one' => 'tahap', 'order' => 'position', 'icon' => 'milestone', 'sub' => 'Perjalanan kontak dari lead sampai pelanggan setia.',
            'cols' => ['Tahap' => fn ($r) => ['dot' => $r->color, 'text' => $r->name], 'Kontak' => fn ($r) => angka($r->contacts()->count()), 'Dihitung pelanggan' => fn ($r) => $r->is_customer ? 'Ya' : 'Belum'],
            'fields' => [['name', 'Nama', 'text', 'required|max:60'], ['color', 'Warna', 'color', 'required'], ['position', 'Urutan', 'number', 'nullable|integer|min:0'], ['is_customer', 'Sudah menjadi pelanggan', 'check', 'boolean']]];
    }

    private static function r_tim(): array
    {
        return ['model' => M\Team::class, 'title' => 'Tim', 'one' => 'tim', 'can' => 'team.manage', 'order' => 'name', 'icon' => 'users', 'with' => 'users', 'sub' => 'Chat dibagikan ke anggota tim sesuai cara bagi.',
            'cols' => ['Tim' => fn ($r) => $r->name, 'Cara bagi' => fn ($r) => \App\Services\Router::STRATEGIES[$r->routing] ?? $r->routing, 'Anggota' => fn ($r) => $r->users->pluck('name')->implode(', ') ?: '-'],
            'fields' => [['name', 'Nama tim', 'text', 'required|max:60'], ['description', 'Keterangan', 'text', 'nullable|max:190'], ['routing', 'Cara bagi chat', 'select', 'required|in:manual,round_robin,least_busy', ['options' => \App\Services\Router::STRATEGIES]], ['members', 'Anggota', 'checks', 'nullable|array', ['options' => Tenant::get()->activeUsers()->pluck('name', 'users.id')->all(), 'value' => fn ($r) => $r->users->pluck('id')]]],
            'after' => fn ($r, $d) => $r->users()->sync(array_intersect(array_map('intval', $d['members'] ?? []), Tenant::get()->activeUsers()->pluck('users.id')->all())), 'skip' => ['members']];
    }

    private static function r_balasan_cepat(): array
    {
        return ['model' => M\CannedResponse::class, 'title' => 'Balasan cepat', 'one' => 'balasan', 'can' => 'inbox.view', 'order' => 'shortcut', 'icon' => 'message-square-quote', 'sub' => 'Ketik / di kotak balasan untuk memakainya. Variabel seperti {{nama_depan}} terisi otomatis.',
            'scope' => fn ($q) => $q->where(fn ($w) => $w->whereNull('user_id')->orWhere('user_id', auth()->id())),
            'cols' => ['Pintasan' => fn ($r) => '/'.$r->shortcut, 'Judul' => fn ($r) => $r->title, 'Isi' => fn ($r) => Str::limit($r->body, 90), 'Milik' => fn ($r) => $r->user_id ? 'Saya' : 'Semua'],
            'fields' => [['shortcut', 'Pintasan', 'text', 'required|max:30|regex:/^[a-z0-9_-]+$/i', ['hint' => 'Satu kata tanpa spasi, misalnya ongkir.']], ['title', 'Judul', 'text', 'required|max:100'], ['body', 'Isi', 'textarea', 'required|max:4000'], ['private', 'Hanya untuk saya', 'check', 'boolean', ['value' => fn ($r) => (bool) $r->user_id]]],
            'before' => fn ($d, $r) => ['user_id' => ! empty($d['private']) || ! izin('settings.manage') ? auth()->id() : null] + $d, 'skip' => ['private']];
    }

    private static function r_makro(): array
    {
        return ['model' => M\Macro::class, 'title' => 'Makro', 'one' => 'makro', 'can' => 'automation.edit', 'order' => 'name', 'icon' => 'zap', 'sub' => 'Beberapa aksi sekaligus dengan satu klik di layar chat.',
            'cols' => ['Makro' => fn ($r) => $r->name, 'Aksi' => fn ($r) => collect($r->actions)->map(fn ($a) => \App\Services\Actions::LIST[$a['type']][0] ?? $a['type'])->implode(', ')],
            'fields' => [['name', 'Nama', 'text', 'required|max:100'], ['actions', 'Aksi', 'actions', 'required|array|min:1']], 'wide' => true,
            'before' => fn ($d) => ['actions' => Meta::cleanActions($d['actions'])] + $d];
    }

    private static function r_skor(): array
    {
        return ['model' => M\ScoreRule::class, 'title' => 'Skor lead', 'one' => 'aturan skor', 'can' => 'automation.edit', 'icon' => 'gauge', 'sub' => 'Skor kontak naik atau turun otomatis saat kejadian ini terjadi.',
            'cols' => ['Nama' => fn ($r) => $r->name, 'Saat' => fn ($r) => EventBus::EVENTS[$r->event] ?? $r->event, 'Kata kunci' => fn ($r) => $r->keyword ?: '-', 'Poin' => fn ($r) => ($r->points > 0 ? '+' : '').$r->points, 'Status' => fn ($r) => self::yn($r->is_active)],
            'fields' => [['name', 'Nama', 'text', 'required|max:100'], ['event', 'Saat', 'select', 'required|in:'.implode(',', array_keys(EventBus::EVENTS)), ['options' => EventBus::EVENTS]], ['keyword', 'Hanya bila pesan mengandung', 'text', 'nullable|max:190', ['hint' => 'Pisahkan dengan koma. Kosongkan untuk semua.']], ['points', 'Poin', 'number', 'required|integer|between:-1000,1000'], ['is_active', 'Aktif', 'check', 'boolean', ['default' => 1]]]];
    }

    private static function r_sla(): array
    {
        return ['model' => M\SlaPolicy::class, 'title' => 'Batas waktu layanan (SLA)', 'one' => 'kebijakan', 'order' => 'position', 'icon' => 'timer', 'sub' => 'Kebijakan pertama yang cocok dari atas yang dipakai.',
            'cols' => ['Nama' => fn ($r) => $r->name, 'Berlaku untuk' => fn ($r) => (M\Conversation::PRIORITIES[$r->priority] ?? 'Semua prioritas').($r->channel ? ', '.$r->channel->name : ''), 'Balasan pertama' => fn ($r) => durasi($r->first_response_minutes * 60), 'Balasan berikutnya' => fn ($r) => durasi($r->next_response_minutes * 60), 'Selesai' => fn ($r) => durasi($r->resolution_minutes * 60)],
            'fields' => [['name', 'Nama', 'text', 'required|max:100'], ['priority', 'Prioritas', 'select', 'nullable|in:low,normal,high,urgent', ['options' => ['' => 'Semua prioritas'] + M\Conversation::PRIORITIES]], ['channel_id', 'Kanal', 'select', ['nullable', self::own('channels')], ['options' => ['' => 'Semua kanal'] + M\Channel::pluck('name', 'id')->all()]], ['first_response_minutes', 'Balasan pertama (menit)', 'number', 'required|integer|min:1', ['default' => 15]], ['next_response_minutes', 'Balasan berikutnya (menit)', 'number', 'required|integer|min:1', ['default' => 30]], ['resolution_minutes', 'Selesai (menit)', 'number', 'required|integer|min:1', ['default' => 1440]], ['business_hours_only', 'Hitung hanya jam kerja', 'check', 'boolean', ['default' => 1]], ['escalate_to', 'Bila lewat, beri tahu', 'select', ['nullable', self::member()], ['options' => self::people('Petugas chat saja')]], ['position', 'Urutan', 'number', 'nullable|integer|min:0']]];
    }

    private static function r_voucher(): array
    {
        return ['model' => M\Voucher::class, 'title' => 'Voucher', 'one' => 'voucher', 'can' => 'commerce.edit', 'back' => 'products.index', 'icon' => 'ticket-percent',
            'cols' => ['Kode' => fn ($r) => $r->code, 'Potongan' => fn ($r) => $r->type === 'percent' ? angka($r->value).'%' : rupiah($r->value), 'Minimal belanja' => fn ($r) => $r->min_order > 0 ? rupiah($r->min_order) : '-', 'Terpakai' => fn ($r) => $r->used.($r->quota ? ' dari '.$r->quota : ''), 'Berlaku' => fn ($r) => ($r->starts_at ? waktu($r->starts_at, 'j M').' - ' : '').($r->ends_at ? waktu($r->ends_at, 'j M Y') : 'tanpa batas'), 'Status' => fn ($r) => self::yn($r->is_active)],
            'fields' => [['code', 'Kode', 'text', 'required|max:30|regex:/^[A-Za-z0-9_-]+$/'], ['type', 'Jenis', 'select', 'required|in:percent,fixed', ['options' => ['percent' => 'Persen', 'fixed' => 'Rupiah']]], ['value', 'Nilai', 'number', 'required|numeric|min:1'], ['min_order', 'Minimal belanja', 'number', 'nullable|numeric|min:0'], ['max_discount', 'Potongan paling besar', 'number', 'nullable|numeric|min:0'], ['quota', 'Kuota', 'number', 'nullable|integer|min:1'], ['starts_at', 'Mulai', 'date', 'nullable|date'], ['ends_at', 'Sampai', 'date', 'nullable|date|after_or_equal:starts_at'], ['is_active', 'Aktif', 'check', 'boolean', ['default' => 1]]],
            'before' => function ($d, $r) {
                $d['code'] = strtoupper($d['code']);
                if ($d['type'] === 'percent' && $d['value'] > 100) {
                    throw \Illuminate\Validation\ValidationException::withMessages(['value' => 'Potongan persen paling besar 100.']);
                }
                if (M\Voucher::where('code', $d['code'])->where('id', '!=', $r->id ?? 0)->exists()) {
                    throw \Illuminate\Validation\ValidationException::withMessages(['code' => 'Kode ini sudah dipakai.']);
                }

                return ['min_order' => $d['min_order'] ?? 0] + $d;
            }];
    }

    private static function r_tingkat(): array
    {
        return ['model' => M\LoyaltyTier::class, 'title' => 'Tingkat pelanggan', 'one' => 'tingkat', 'back' => 'loyalty.index', 'order' => 'min_spend', 'icon' => 'medal',
            'cols' => ['Tingkat' => fn ($r) => ['dot' => $r->color, 'text' => $r->name], 'Mulai belanja' => fn ($r) => rupiah($r->min_spend), 'Pengali poin' => fn ($r) => angka($r->multiplier, 2).' kali', 'Keuntungan' => fn ($r) => $r->perks, 'Anggota' => fn ($r) => angka($r->contacts()->count())],
            'fields' => [['name', 'Nama', 'text', 'required|max:60'], ['color', 'Warna', 'color', 'required'], ['min_spend', 'Total belanja minimal', 'number', 'required|numeric|min:0'], ['multiplier', 'Pengali poin', 'number', 'required|numeric|min:0.1|max:10', ['default' => 1, 'step' => '0.05']], ['perks', 'Keuntungan', 'text', 'nullable|max:190']]];
    }

    private static function r_hadiah(): array
    {
        return ['model' => M\Reward::class, 'title' => 'Hadiah', 'one' => 'hadiah', 'back' => 'loyalty.index', 'order' => 'points', 'icon' => 'gift',
            'cols' => ['Hadiah' => fn ($r) => $r->name, 'Keterangan' => fn ($r) => $r->description, 'Poin' => fn ($r) => angka($r->points), 'Stok' => fn ($r) => $r->stock ?? 'Tidak dibatasi', 'Status' => fn ($r) => self::yn($r->is_active)],
            'fields' => [['name', 'Nama', 'text', 'required|max:100'], ['description', 'Keterangan', 'text', 'nullable|max:190'], ['points', 'Poin', 'number', 'required|integer|min:1'], ['stock', 'Stok', 'number', 'nullable|integer|min:0', ['hint' => 'Kosongkan bila tidak dibatasi.']], ['is_active', 'Aktif', 'check', 'boolean', ['default' => 1]]]];
    }

    private static function r_layanan(): array
    {
        return ['model' => M\Service::class, 'title' => 'Layanan booking', 'one' => 'layanan', 'can' => 'commerce.edit', 'back' => 'bookings.index', 'order' => 'name', 'icon' => 'calendar-clock',
            'cols' => ['Layanan' => fn ($r) => $r->name, 'Durasi' => fn ($r) => $r->duration.' menit', 'Harga' => fn ($r) => $r->price > 0 ? rupiah($r->price) : 'Gratis', 'Uang muka' => fn ($r) => $r->deposit > 0 ? rupiah($r->deposit) : '-', 'Kapasitas' => fn ($r) => $r->capacity.' orang', 'Status' => fn ($r) => self::yn($r->is_active)],
            'fields' => [['name', 'Nama', 'text', 'required|max:100'], ['description', 'Keterangan', 'text', 'nullable|max:190'], ['duration', 'Durasi (menit)', 'number', 'required|integer|min:5|max:1440', ['default' => 60]], ['buffer', 'Jeda setelahnya (menit)', 'number', 'nullable|integer|min:0|max:240'], ['capacity', 'Kapasitas per jadwal', 'number', 'required|integer|min:1|max:500', ['default' => 1]], ['price', 'Harga', 'number', 'nullable|numeric|min:0'], ['deposit', 'Uang muka saat booking', 'number', 'nullable|numeric|min:0'], ['staff_ids', 'Petugas', 'checks', 'nullable|array', ['options' => Tenant::get()->activeUsers()->pluck('name', 'users.id')->all(), 'hint' => 'Kosongkan bila layanan tidak terikat petugas.']], ['is_active', 'Bisa dibooking', 'check', 'boolean', ['default' => 1]]],
            'before' => fn ($d) => ['staff_ids' => array_map('intval', $d['staff_ids'] ?? []), 'buffer' => $d['buffer'] ?? 0, 'price' => $d['price'] ?? 0, 'deposit' => $d['deposit'] ?? 0] + $d];
    }

    private static function r_kategori_artikel(): array
    {
        return ['model' => M\KbCategory::class, 'title' => 'Kategori artikel', 'one' => 'kategori', 'can' => 'kb.edit', 'back' => 'kb.index', 'order' => 'position', 'icon' => 'folder',
            'cols' => ['Kategori' => fn ($r) => $r->name, 'Keterangan' => fn ($r) => $r->description, 'Artikel' => fn ($r) => $r->articles()->count()],
            'fields' => [['name', 'Nama', 'text', 'required|max:100'], ['description', 'Keterangan', 'text', 'nullable|max:190'], ['position', 'Urutan', 'number', 'nullable|integer|min:0']]];
    }

    private static function r_survei(): array
    {
        return ['model' => M\Survey::class, 'title' => 'Survei', 'one' => 'survei', 'back' => 'surveys.index', 'icon' => 'smile',
            'cols' => ['Nama' => fn ($r) => $r->name, 'Jenis' => fn ($r) => strtoupper($r->type), 'Dikirim saat' => fn ($r) => Surveys::TRIGGERS[$r->trigger] ?? $r->trigger, 'Jawaban' => fn ($r) => $r->responses()->whereNotNull('answered_at')->count(), 'Status' => fn ($r) => self::yn($r->is_active)],
            'fields' => [['name', 'Nama', 'text', 'required|max:100'], ['type', 'Jenis', 'select', 'required|in:csat,nps', ['options' => ['csat' => 'CSAT, nilai 1 sampai 5', 'nps' => 'NPS, nilai 0 sampai 10']]], ['question', 'Pertanyaan', 'text', 'required|max:500'], ['follow_up', 'Pertanyaan lanjutan', 'text', 'nullable|max:500'], ['trigger', 'Dikirim saat', 'select', 'required|in:'.implode(',', array_keys(Surveys::TRIGGERS)), ['options' => Surveys::TRIGGERS]], ['delay_minutes', 'Tunggu (menit)', 'number', 'nullable|integer|min:0'], ['google_review_url', 'Tautan ulasan Google', 'url', 'nullable|url|max:500', ['hint' => 'Ditawarkan ke semua yang sudah menjawab, apa pun nilainya. Google melarang memilih hanya yang puas.']], ['is_active', 'Aktif', 'check', 'boolean', ['default' => 1]]],
            'before' => fn ($d) => ['delay_minutes' => $d['delay_minutes'] ?? 0] + $d];
    }

    private static function r_kriteria(): array
    {
        return ['model' => M\QaCriterion::class, 'title' => 'Kriteria mutu', 'one' => 'kriteria', 'can' => 'qa.review', 'back' => 'qa.index', 'icon' => 'list-checks',
            'cols' => ['Kriteria' => fn ($r) => $r->name, 'Penjelasan' => fn ($r) => $r->description, 'Bobot' => fn ($r) => $r->weight],
            'fields' => [['name', 'Nama', 'text', 'required|max:60'], ['description', 'Penjelasan', 'textarea', 'nullable|max:500'], ['weight', 'Bobot', 'number', 'required|integer|min:1|max:100', ['default' => 20]]]];
    }

    private static function r_target(): array
    {
        $m = ['won_value' => 'Nilai deal menang', 'won_count' => 'Jumlah deal menang', 'order_value' => 'Nilai pesanan lunas'];

        return ['model' => M\Target::class, 'title' => 'Target penjualan', 'one' => 'target', 'back' => 'reports.index', 'order' => 'period', 'icon' => 'target', 'sub' => 'Pencapaian dan komisi terlihat di Laporan, tab Penjualan.',
            'cols' => ['Untuk' => fn ($r) => $r->user?->name ?? ($r->team ? 'Tim '.$r->team->name : 'Seluruh bisnis'), 'Bulan' => fn ($r) => waktu($r->period.'-01 12:00', 'F Y'), 'Ukuran' => fn ($r) => $m[$r->metric] ?? $r->metric, 'Target' => fn ($r) => $r->metric === 'won_count' ? angka($r->value) : rupiah($r->value), 'Komisi' => fn ($r) => $r->commission_rate > 0 ? angka($r->commission_rate, 1).'%' : '-'],
            'fields' => [['user_id', 'Untuk anggota', 'select', ['nullable', self::member()], ['options' => self::people('Seluruh bisnis')]], ['period', 'Bulan', 'month', 'required|date_format:Y-m'], ['metric', 'Ukuran', 'select', 'required|in:'.implode(',', array_keys($m)), ['options' => $m]], ['value', 'Target', 'number', 'required|numeric|min:1'], ['commission_rate', 'Komisi (persen)', 'number', 'nullable|numeric|min:0|max:100', ['step' => '0.1']]],
            'before' => fn ($d) => ['commission_rate' => $d['commission_rate'] ?? 0] + $d];
    }

    private static function r_biaya_iklan(): array
    {
        return ['model' => M\AdCost::class, 'title' => 'Biaya iklan', 'one' => 'biaya', 'back' => 'reports.index', 'order' => 'period', 'icon' => 'badge-dollar-sign', 'sub' => 'Isi biaya per bulan supaya laporan iklan bisa menghitung balik modal.',
            'cols' => ['Iklan' => fn ($r) => $r->name, 'ID iklan' => fn ($r) => $r->ad_id, 'Bulan' => fn ($r) => waktu($r->period.'-01 12:00', 'F Y'), 'Biaya' => fn ($r) => rupiah($r->cost)],
            'fields' => [['name', 'Nama iklan', 'text', 'required|max:190'], ['ad_id', 'ID iklan', 'text', 'required|max:100'], ['period', 'Bulan', 'month', 'required|date_format:Y-m'], ['cost', 'Biaya', 'number', 'required|numeric|min:0']]];
    }

    private static function r_rangkaian(): array
    {
        return ['model' => M\Sequence::class, 'title' => 'Rangkaian pesan', 'one' => 'rangkaian', 'can' => 'automation.edit', 'back' => 'automation.index', 'order' => 'name', 'icon' => 'mails', 'sub' => 'Pesan berurutan yang berhenti sendiri saat pelanggan membalas. Masukkan kontak dari halaman kontak atau lewat otomasi.', 'wide' => true,
            'cols' => ['Nama' => fn ($r) => $r->name, 'Kanal' => fn ($r) => $r->channel?->name ?? 'Kanal terakhir kontak', 'Langkah' => fn ($r) => count($r->steps), 'Sedang berjalan' => fn ($r) => $r->enrollments()->where('status', 'active')->count(), 'Selesai' => fn ($r) => $r->enrollments()->where('status', 'done')->count(), 'Status' => fn ($r) => self::yn($r->is_active)],
            'fields' => [['name', 'Nama', 'text', 'required|max:100'], ['channel_id', 'Kanal', 'select', ['nullable', self::own('channels')], ['options' => ['' => 'Kanal terakhir kontak'] + M\Channel::pluck('name', 'id')->all()]], ['steps', 'Langkah', 'steps', 'required|array|min:1|max:30', ['templates' => M\MessageTemplate::where('status', 'APPROVED')->pluck('name', 'id')->all()]], ['stop_on_reply', 'Berhenti saat pelanggan membalas', 'check', 'boolean', ['default' => 1]], ['is_active', 'Aktif', 'check', 'boolean', ['default' => 1]]],
            'before' => fn ($d) => ['steps' => collect($d['steps'])->map(fn ($s) => ['days' => max(0, (int) ($s['days'] ?? 0)), 'hours' => max(0, (int) ($s['hours'] ?? 0)), 'body' => (string) ($s['body'] ?? ''), 'template_id' => ($s['template_id'] ?? '') ?: null])->filter(fn ($s) => trim($s['body']) !== '' || $s['template_id'])->values()->all()] + $d];
    }

    private static function r_webhook(): array
    {
        return ['model' => M\OutgoingWebhook::class, 'title' => 'Webhook keluar', 'one' => 'webhook', 'back' => 'integrations.index', 'icon' => 'webhook', 'sub' => 'Aplikasi lain diberi tahu setiap kali kejadian terpilih terjadi.', 'wide' => true,
            'cols' => ['Nama' => fn ($r) => $r->name, 'Alamat' => fn ($r) => Str::limit($r->url, 45), 'Kejadian' => fn ($r) => count($r->events), 'Terakhir' => fn ($r) => ($l = $r->deliveries()->latest('id')->first()) ? (['done' => 'Berhasil', 'sent' => 'Berhasil', 'failed' => 'Gagal', 'pending' => 'Menunggu'][$l->status] ?? $l->status).' '.lalu($l->updated_at) : 'Belum pernah', 'Status' => fn ($r) => self::yn($r->is_active)],
            'fields' => [['name', 'Nama', 'text', 'required|max:100'], ['format', 'Bentuk', 'select', 'required|in:json,slack,discord', ['options' => ['json' => 'JSON bertanda tangan', 'slack' => 'Pesan Slack', 'discord' => 'Pesan Discord']]], ['url', 'Alamat', 'url', 'required|url|starts_with:https://|max:500'], ['events', 'Kejadian', 'checks', 'required|array|min:1', ['options' => EventBus::EVENTS]], ['is_active', 'Aktif', 'check', 'boolean', ['default' => 1]]],
            'before' => function ($d, $r) {
                try {
                    SafeHttp::check($d['url']);
                } catch (\Throwable $e) {
                    throw \Illuminate\Validation\ValidationException::withMessages(['url' => $e->getMessage()]);
                }
                if (! $r->exists) {
                    $d['secret'] = Str::random(40);
                }

                return ['events' => array_values(array_intersect($d['events'], array_keys(EventBus::EVENTS)))] + $d;
            }];
    }

    private static function r_tautan(): array
    {
        return ['model' => M\ChatLink::class, 'title' => 'Tautan chat dan QR', 'one' => 'tautan', 'can' => 'campaigns.send', 'back' => 'campaigns.index', 'order' => 'name', 'icon' => 'qr-code', 'sub' => 'Tautan pendek ke chat dengan pesan pembuka. Jumlah klik dan sumber kontaknya tercatat.', 'extra' => 'qr',
            'cols' => ['Nama' => fn ($r) => $r->name, 'Tautan' => fn ($r) => ['copy' => route('public.link', $r->code)], 'Sumber' => fn ($r) => $r->source, 'Klik' => fn ($r) => angka($r->clicks)],
            'fields' => [['name', 'Nama', 'text', 'required|max:100'], ['target', 'Tujuan', 'url', 'required|url|starts_with:https://|max:500', ['hint' => 'Misalnya https://wa.me/62812... atau tautan DM Instagram.']], ['text', 'Pesan pembuka', 'text', 'nullable|max:500'], ['source', 'Sumber', 'text', 'nullable|max:60', ['hint' => 'Misalnya brosur, kemasan, atau kasir.']]],
            'before' => fn ($d, $r) => ($r->exists ? [] : ['code' => Str::lower(Str::random(7))]) + $d];
    }
}
