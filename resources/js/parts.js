import Sortable from 'sortablejs';
import { api, kabar, rupiah } from './core.js';

/** Papan kanban: seret kartu antar kolom. */
export const kanban = (cfg) => ({
    init() {
        if (!cfg.edit) return;
        this.$el.querySelectorAll('[data-col]').forEach((el) => Sortable.create(el, {
            group: 'papan', animation: 130, delay: 120, delayOnTouchOnly: true, ghostClass: 'opacity-40',
            onEnd: async (e) => {
                if (e.from === e.to && e.oldIndex === e.newIndex) return;
                try {
                    await api(cfg.url.replace('ID', e.item.dataset.id), 'POST', { [cfg.field]: e.to.dataset.col, position: e.newIndex });
                    this.hitung();
                } catch (err) {
                    e.from.insertBefore(e.item, e.from.children[e.oldIndex] || null);
                    kabar(err.message, true);
                }
            },
        }));
    },
    hitung() {
        this.$el.querySelectorAll('[data-col]').forEach((el) => {
            const cards = [...el.querySelectorAll('[data-id]')];
            const head = this.$el.querySelector(`[data-head="${el.dataset.col}"]`);
            if (!head) return;
            head.querySelector('[data-n]').textContent = cards.length;
            const sum = head.querySelector('[data-sum]');
            if (sum) sum.textContent = rupiah(cards.reduce((a, c) => a + Number(c.dataset.value || 0), 0));
        });
    },
});

/** Baris barang untuk penawaran, deal, dan pesanan. */
export const itemsEditor = (rows, products, opt = {}) => ({
    rows: rows.length ? rows : [{ product_id: '', name: '', qty: 1, price: 0, discount: 0 }], products, discount: opt.discount || 0, tax: opt.tax || 0, shipping: opt.shipping || 0,
    add() { this.rows.push({ product_id: '', name: '', qty: 1, price: 0, discount: 0 }); },
    opsi(r) { return this.products.find((x) => String(x.id) === String(r.product_id))?.variants || []; },
    pilihVariasi(r) { const v = this.opsi(r).find((x) => String(x.id) === String(r.variant_id)); const p = this.products.find((x) => String(x.id) === String(r.product_id)); if (v) { r.name = p.name + ' - ' + v.name; r.price = v.price; } },
    pick(r) { r.variant_id = ''; const p = this.products.find((x) => String(x.id) === String(r.product_id)); if (p) { r.name = p.name; r.price = p.price; } },
    line(r) { return r.qty * r.price * (1 - (r.discount || 0) / 100); },
    get sub() { return this.rows.reduce((a, r) => a + this.line(r), 0); },
    get taxed() { return Math.max(0, this.sub - this.discount) * (this.tax / 100); },
    get total() { return Math.max(0, this.sub - this.discount) + this.taxed + Number(this.shipping || 0); },
    rp: rupiah,
});

/** Daftar aksi untuk otomasi dan makro. */
export const actionsEditor = (rows, meta) => ({
    rows: (rows || []).map((r) => ({ ...r })), meta,
    kind(t) { return this.meta.actions[t]?.[1] || 'text'; },
    add() { this.rows.push({ type: 'send_message', value: '' }); },
    move(i, d) { const j = i + d; if (j < 0 || j >= this.rows.length) return; [this.rows[i], this.rows[j]] = [this.rows[j], this.rows[i]]; },
});

/** Syarat segmen dan otomasi. */
export const rulesEditor = (rows, meta, match = 'all') => ({
    rows: (rows || []).map((r) => ({ ...r })), meta, match, count: null,
    kind(f) { return this.meta.fields[f]?.[1] || 'text'; },
    ops(f) { return this.meta.ops[this.kind(f)] || this.meta.ops.default || this.meta.ops; },
    add() { const f = Object.keys(this.meta.fields)[0]; this.rows.push({ field: f, op: Object.keys(this.ops(f))[0], value: '' }); },
    fix(r) { if (!this.ops(r.field)[r.op]) r.op = Object.keys(this.ops(r.field))[0]; r.value = ''; },
    async hitung(url) { try { this.count = (await api(url, 'POST', { rules: this.rows, match: this.match })).count; } catch (e) { kabar(e.message, true); } },
});

/** Langkah rangkaian pesan. */
export const stepsEditor = (rows) => ({
    rows: rows?.length ? rows.map((r) => ({ days: 0, hours: 0, body: '', template_id: '', ...r })) : [{ days: 0, hours: 1, body: '', template_id: '' }],
    add() { this.rows.push({ days: 1, hours: 0, body: '', template_id: '' }); },
});

/** Kolom formulir lead. */
export const fieldsEditor = (rows) => ({
    rows: rows.map((r) => ({ required: false, options: '', ...r })),
    add(type = 'text') { this.rows.push({ key: 'isian_' + Math.random().toString(36).slice(2, 7), label: 'Isian baru', type, required: false, options: '' }); },
    move(i, d) { const j = i + d; if (j < 0 || j >= this.rows.length) return; [this.rows[i], this.rows[j]] = [this.rows[j], this.rows[i]]; },
});

/** Toko publik: keranjang, ongkir, checkout. */
export const store = (cfg) => ({
    products: cfg.products, cart: {}, q: '', cat: '', step: 'toko', kota: '', dest: '', destId: '', dests: [], rates: [], rate: null, busy: false,
    init() { if (cfg.add && this.find(cfg.add)) this.plus(this.find(cfg.add)); },
    find(id) { const [a, b] = String(id).split('-'); const p = this.products.find((x) => x.id === Number(a)); const v = b && p?.variants.find((x) => x.id === Number(b)); return v ? { ...p, id: `${p.id}-${v.id}`, name: `${p.name} - ${v.name}`, price: v.price, stock: v.stock, weight: v.weight ?? p.weight } : p; },
    pilih: {},
    jual(p) { return p.variants.length ? (this.pilih[p.id] ? this.find(this.pilih[p.id]) : null) : p; },
    harga(p) { const j = this.jual(p); if (j) return this.rp(j.price); const a = p.variants.map((v) => v.price); return Math.min(...a) === Math.max(...a) ? this.rp(a[0]) : this.rp(Math.min(...a)) + ' - ' + this.rp(Math.max(...a)); },
    get shown() { const q = this.q.toLowerCase(); return this.products.filter((p) => (!this.cat || p.category === this.cat) && (!q || p.name.toLowerCase().includes(q))); },
    get lines() { return Object.entries(this.cart).filter(([, n]) => n > 0).map(([id, n]) => ({ ...this.find(id), n })); },
    get sub() { return this.lines.reduce((a, l) => a + l.price * l.n, 0); },
    get weight() { return this.lines.reduce((a, l) => a + l.weight * l.n, 0); },
    get ship() { return this.rate !== null && this.rates[this.rate] ? this.rates[this.rate].cost : 0; },
    get total() { return this.sub + this.ship; },
    plus(p) { const n = (this.cart[p.id] || 0) + 1; if (p.stock !== null && n > p.stock) return kabar('Stok tinggal ' + p.stock, true); this.cart[p.id] = n; this.rates = []; this.rate = null; },
    minus(p) { this.cart[p.id] = Math.max(0, (this.cart[p.id] || 0) - 1); this.rates = []; this.rate = null; },
    async cariTujuan() { if (this.dest.length < 3) return; try { this.dests = await api(cfg.dest + '?q=' + encodeURIComponent(this.dest)); } catch (e) { kabar(e.message, true); } },
    async ongkir() { this.busy = true; try { this.rates = await api(cfg.rates, 'POST', { destination: this.destId, weight: this.weight }); this.rate = this.rates.length ? 0 : null; if (!this.rates.length) kabar('Ongkir ke tujuan ini tidak ditemukan', true); } catch (e) { kabar(e.message, true); } this.busy = false; },
    rp: rupiah,
});

export const booking = (cfg) => ({
    service: cfg.first, date: cfg.today, slots: null, time: '',
    init() { this.muat(); this.$watch('service', () => this.muat()); this.$watch('date', () => this.muat()); },
    async muat() { this.slots = null; this.time = ''; if (!this.service || !this.date) return; try { this.slots = await api(`${cfg.url}?service=${this.service}&date=${this.date}`); } catch (e) { this.slots = []; kabar(e.message, true); } },
});

/** Tanda tangan di kanvas untuk menerima penawaran. */
export const signature = () => ({
    data: '', drawing: false,
    init() {
        const c = this.$refs.pad, x = c.getContext('2d');
        const fit = () => { const r = c.getBoundingClientRect(); c.width = r.width * 2; c.height = r.height * 2; x.scale(2, 2); x.lineWidth = 2; x.lineCap = 'round'; x.strokeStyle = '#13201b'; this.data = ''; };
        fit();
        // Kotak yang tadinya tersembunyi baru punya ukuran setelah dibuka.
        addEventListener('ttd', () => setTimeout(fit, 30));
        const at = (e) => { const r = c.getBoundingClientRect(); return [e.clientX - r.left, e.clientY - r.top]; };
        c.addEventListener('pointerdown', (e) => { this.drawing = true; c.setPointerCapture(e.pointerId); x.beginPath(); x.moveTo(...at(e)); });
        c.addEventListener('pointermove', (e) => { if (!this.drawing) return; x.lineTo(...at(e)); x.stroke(); });
        c.addEventListener('pointerup', () => { this.drawing = false; this.data = c.toDataURL('image/png'); });
        this.hapus = () => { x.clearRect(0, 0, c.width, c.height); this.data = ''; };
    },
    hapus() {},
});

/** Formulir broadcast: pratinjau dan perkiraan penerima. */
export const campaign = (cfg) => ({
    ...cfg.data, templates: cfg.templates, channels: cfg.channels, est: null, busy: false, goal: '',
    init() { this.hitung(); ['channel_id', 'audience', 'segment_id', 'tag_id', 'message_template_id', 'fallback_channel_id', 'per_minute'].forEach((k) => this.$watch(k, () => this.hitung())); },
    get channel() { return this.channels.find((c) => String(c.id) === String(this.channel_id)); },
    get tpl() { return this.templates.find((t) => String(t.id) === String(this.message_template_id)); },
    get tplList() { return this.templates.filter((t) => !t.channel_id || String(t.channel_id) === String(this.channel_id)); },
    get varCount() { const m = [...(this.tpl?.body || '').matchAll(/\{\{(\d+)\}\}/g)].map((x) => +x[1]); return m.length ? Math.max(...m) : 0; },
    preview(b) {
        let t = this.tpl && this.channel?.templates ? this.tpl.body : b || '';
        t = t.replace(/\{\{(\d+)\}\}/g, (_, n) => this.variables[n - 1] || `{{${n}}}`);
        return t.replace(/\{\{\s*nama_depan\s*\}\}/g, 'Sari').replace(/\{\{\s*nama\s*\}\}/g, 'Sari Wulandari').replace(/\{\{\s*bisnis\s*\}\}/g, cfg.business).replace(/\{\{\s*link\s*\}\}/g, cfg.host + '/k/abc123');
    },
    async hitung() { if (!this.channel_id) return; try { this.est = await api(cfg.url, 'POST', { channel_id: this.channel_id, fallback_channel_id: this.fallback_channel_id || null, message_template_id: this.message_template_id || null, audience: this.audience, segment_id: this.segment_id || null, tag_id: this.tag_id || null, per_minute: this.per_minute }); } catch { this.est = null; } },
    async tulis(url) { if (!this.goal) return kabar('Tulis dulu tujuan pesannya', true); this.busy = true; try { this.body = (await api(url, 'POST', { goal: this.goal })).text; } catch (e) { kabar(e.message, true); } this.busy = false; },
    rp: rupiah,
});

/** Check-in kunjungan dengan GPS, tetap tersimpan saat tidak ada sinyal. */
export const kunjungan = (cfg) => ({
    busy: false, antre: JSON.parse(localStorage.antreKunjungan || '[]'), contact_id: '', purpose: '', rute: null,
    async urutkan() { this.busy = true; try { const l = await this.lokasi(); this.rute = await api(`${cfg.route}?lat=${l.lat}&lng=${l.lng}`); if (!this.rute.stops.length) kabar('Belum ada pelanggan terjadwal yang punya titik peta', true); } catch (e) { kabar(e.message, true); } this.busy = false; },
    init() { addEventListener('online', () => this.kirimAntre()); if (navigator.onLine) this.kirimAntre(); },
    lokasi() { return new Promise((ok, no) => navigator.geolocation ? navigator.geolocation.getCurrentPosition((p) => ok({ lat: p.coords.latitude, lng: p.coords.longitude, accuracy: Math.round(p.coords.accuracy) }), () => no(new Error('Lokasi tidak bisa dibaca. Izinkan akses lokasi di browser.')), { enableHighAccuracy: true, timeout: 15000 }) : no(new Error('Perangkat ini tidak punya GPS.'))); },
    async masuk(planned = null) {
        this.busy = true;
        try {
            const l = await this.lokasi();
            const d = { ...l, visit_id: planned, contact_id: this.contact_id || null, purpose: this.purpose, at: new Date().toISOString(), client_uuid: crypto.randomUUID() };
            if (!navigator.onLine) { this.antre.push(d); localStorage.antreKunjungan = JSON.stringify(this.antre); kabar('Tidak ada sinyal. Check-in disimpan dan dikirim nanti.'); }
            else { const r = await api(cfg.in, 'POST', d); kabar(r.text); setTimeout(() => location.reload(), 900); }
        } catch (e) { kabar(e.message, true); }
        this.busy = false;
    },
    async kirimAntre() {
        if (!this.antre.length) return;
        for (const d of [...this.antre]) { try { await api(cfg.in, 'POST', d); this.antre.shift(); } catch { break; } }
        localStorage.antreKunjungan = JSON.stringify(this.antre);
        if (!this.antre.length) { kabar('Check-in tertunda sudah terkirim'); setTimeout(() => location.reload(), 1200); }
    },
    async keluar(form) {
        this.busy = true;
        try { const l = await this.lokasi().catch(() => ({})); const f = new FormData(form); Object.entries(l).forEach(([k, v]) => f.append(k, v)); await api(form.action, 'POST', f); location.reload(); } catch (e) { kabar(e.message, true); }
        this.busy = false;
    },
});

/** Baca CSV dengan tanda kutip, koma, titik koma, atau tab. */
export function csv(text) {
    text = text.replace(/^\uFEFF/, '');
    const first = text.split(/\r?\n/, 1)[0];
    const sep = [';', '\t', ','].map((s) => [s, first.split(s).length]).sort((a, b) => b[1] - a[1])[0][0];
    const out = []; let row = [], cell = '', q = false;
    for (let i = 0; i < text.length; i++) {
        const c = text[i];
        if (q) { if (c === '"') { if (text[i + 1] === '"') { cell += '"'; i++; } else q = false; } else cell += c; }
        else if (c === '"') q = true;
        else if (c === sep) { row.push(cell); cell = ''; }
        else if (c === '\n' || c === '\r') { if (c === '\r' && text[i + 1] === '\n') i++; row.push(cell); cell = ''; if (row.some((x) => x.trim())) out.push(row); row = []; }
        else cell += c;
    }
    row.push(cell); if (row.some((x) => x.trim())) out.push(row);
    return out;
}

export const impor = (targets) => ({
    targets, head: [], rows: [], map: {}, tag: '', update: true, busy: false, maju: 0, hasil: null,
    async baca(file) {
        if (!file) return;
        if (/\.xlsx?$/i.test(file.name)) return kabar('Simpan dulu sebagai CSV dari Excel.', true);
        const all = csv(await file.text());
        if (all.length < 2) return kabar('Berkasnya kosong atau hanya berisi judul kolom.', true);
        this.head = all[0]; this.rows = all.slice(1);
        const guess = { name: /^(nama|name|full ?name|nama lengkap)/i, phone: /(hp|telp|telepon|phone|whatsapp|wa|nomor|mobile)/i, email: /mail/i, company: /(perusahaan|company|instansi)/i, city: /(kota|city|kabupaten)/i, province: /prov/i, address: /(alamat|address)/i, birthday: /(lahir|birth|ultah)/i, job_title: /(jabatan|title|posisi)/i, source: /(sumber|source)/i, tags: /(label|tag)/i };
        const used = new Set();
        this.head.forEach((h, i) => { const k = Object.keys(guess).find((x) => !used.has(x) && guess[x].test(h)) || Object.keys(this.targets).find((x) => this.targets[x].toLowerCase() === h.trim().toLowerCase() && !used.has(x)) || ''; this.map[i] = k; used.add(k); });
    },
    async kirim() {
        if (!Object.values(this.map).some((v) => ['name', 'phone', 'email'].includes(v))) return kabar('Pilih kolom untuk nama, nomor HP, atau email dulu.', true);
        this.busy = true;
        const sum = { new: 0, updated: 0, skipped: 0, errors: [] };
        try {
            for (let i = 0; i < this.rows.length; i += 100) {
                const rows = this.rows.slice(i, i + 100).map((r, n) => { const o = { _row: i + n + 2 }; Object.entries(this.map).forEach(([c, k]) => { if (k) o[k] = r[c]; }); return o; });
                const d = await api('/app/kontak/impor', 'POST', { rows, tag: this.tag || null, update: this.update });
                sum.new += d.new; sum.updated += d.updated; sum.skipped += d.skipped; sum.errors.push(...d.errors);
                this.maju = Math.round((100 * Math.min(i + 100, this.rows.length)) / this.rows.length);
            }
            this.hasil = sum;
        } catch (e) { kabar(e.message + ' Sebagian kontak mungkin sudah masuk; aman untuk diulang.', true); }
        this.busy = false;
    },
});

/** Isi formulir kontak dari foto kartu nama. */
export const kartuNama = (url) => ({
    busy: false,
    async baca(e) {
        const file = e.target.files[0]; if (!file) return;
        this.busy = true; const f = new FormData(); f.append('photo', file);
        try { const d = await api(url, 'POST', f); Object.entries(d).forEach(([k, v]) => { const x = this.$root.querySelector(`[name="${k}"]`); if (x && v) x.value = v; }); kabar('Kartu terbaca. Periksa dulu sebelum disimpan.'); } catch (err) { kabar(err.message, true); }
        this.busy = false; e.target.value = '';
    },
});

/** Pembuat landing page dan email. Pratinjau dirakit server supaya sama persis dengan hasil akhirnya. */
export const pageEditor = (cfg) => ({
    ...cfg, pilih: null, hp: false, busy: false, kotor: false, geser: null, atas: null, n: 0, tunda: null,
    init() {
        // Isi yang belum ada dilengkapi supaya semua kolom bisa langsung diikat.
        this.blocks = this.blocks.map((b) => this.lengkapi(b));
        this.$watch('blocks', () => this.berubah()); this.$watch('color', () => this.berubah()); this.$watch('meta', () => { this.kotor = true; });
        addEventListener('beforeunload', (e) => { if (this.kotor) e.preventDefault(); });
        this.gambar();
    },
    lengkapi(b) { const d = { ...(b.data || {}) }; this.defs[b.type].fields.forEach(([k, , t]) => { d[k] ??= t === 'items' || t === 'products' ? [] : ''; }); return { type: b.type, data: d, k: ++this.n }; },
    berubah() { this.kotor = true; clearTimeout(this.tunda); this.tunda = setTimeout(() => this.gambar(), 450); },
    kirim() { return { blocks: this.blocks.map(({ type, data }) => ({ type, data })), color: this.color }; },
    async gambar() {
        try {
            const { html } = await api(this.preview, 'POST', this.kirim()); const f = this.$refs.frame; const y = f.contentWindow?.scrollY || 0;
            f.onload = () => { const d = f.contentDocument; f.contentWindow.scrollTo(0, y); d.addEventListener('click', (e) => { e.preventDefault(); const b = e.target.closest('[data-blok]'); if (b) this.pilih = +b.dataset.blok; }, true); d.addEventListener('submit', (e) => e.preventDefault(), true); };
            f.srcdoc = html;
        } catch (e) { kabar(e.message, true); }
    },
    ringkas(b) { return String(b.data.title || b.data.label || b.data.body || b.data.url || '').slice(0, 40); },
    tambah(t) { this.blocks.push(this.lengkapi({ type: t, data: JSON.parse(JSON.stringify(this.defs[t].data)) })); this.pilih = this.blocks.length - 1; },
    pindah(a, b) { if (a === null || a === b) return; const [x] = this.blocks.splice(a, 1); this.blocks.splice(b, 0, x); this.geser = this.atas = null; },
    gandakan(i) { const { type, data } = this.blocks[i]; this.blocks.splice(i + 1, 0, this.lengkapi({ type, data: JSON.parse(JSON.stringify(data)) })); this.pilih = i + 1; },
    hapus(i) { this.pilih = null; this.blocks.splice(i, 1); },
    async unggah(e, o, k) { const file = e.target.files[0]; if (!file) return; const f = new FormData(); f.append('file', file); try { o[k] = (await api(this.image, 'POST', f)).path; } catch (err) { kabar(err.message, true); } e.target.value = ''; },
    async simpan() { this.busy = true; try { const r = await api(this.save, 'PUT', { ...this.kirim(), ...this.meta }); this.meta.slug = r.slug; this.url = r.url; this.meta.published_at = r.published_at || ''; this.$nextTick(() => { this.kotor = false; }); kabar(r.text); } catch (e) { kabar(e.message, true); } this.busy = false; },
});

export const hitungMundur = (until) => ({
    kini: Date.now(), init() { setInterval(() => { this.kini = Date.now(); }, 1000); },
    get lewat() { return this.kini >= new Date(until).getTime(); },
    get sisa() { const s = Math.max(0, Math.floor((new Date(until).getTime() - this.kini) / 1000)); return [[Math.floor(s / 86400), 'hari'], [Math.floor(s / 3600) % 24, 'jam'], [Math.floor(s / 60) % 60, 'menit'], [s % 60, 'detik']]; },
});

export const sambungHp = () => ({
    kode: '', tautan: '', sibuk: false,
    async buat() { this.sibuk = true; this.kode = ''; try { const d = await api('/app/sambung-hp', 'POST'); this.tautan = d.link; this.kode = d.code; } catch (e) { kabar(e.message, true); } this.sibuk = false; },
});

export const menuSitus = (awal) => ({
    n: 0, menu: [],
    init() { const isi = (m) => { const [k, ...x] = String(m.to ?? 'home').split(':'); return { k: ++this.n, label: m.label || '', jenis: k === 'url' ? 'url' : m.to ?? 'home', alamat: k === 'url' ? x.join(':') : '', items: (m.items || []).map(isi) }; }; this.menu = awal.map(isi); },
    baru() { return { k: ++this.n, label: '', jenis: 'home', alamat: '', items: [] }; },
    ke(m) { return m.jenis === 'url' ? 'url:' + m.alamat.trim() : m.jenis; },
    geser(l, i, d) { const [x] = l.splice(i, 1); l.splice(i + d, 0, x); },
});

export const chatBlibli = (alamat) => ({
    url: '', galat: '', sibuk: false,
    init() { this.buka(); },
    async token() { this.sibuk = true; this.galat = ''; try { return (await api(alamat, 'POST', {})).url; } catch (e) { this.galat = e.message; return null; } finally { this.sibuk = false; } },
    async buka() { this.url = await this.token() || ''; },
    // Browser yang menolak cookie pihak ketiga tidak bisa memuat layar ini di dalam halaman.
    async tab() { const w = window.open('', '_blank'); const u = await this.token(); if (u && w) { w.opener = null; w.location = u; } else w?.close(); },
});
