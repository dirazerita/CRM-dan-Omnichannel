import { api, kabar, rupiah } from './core.js';

const base = '/app/inbox';

export const inbox = (cfg) => ({
    // daftar
    list: [], more: false, page: 1, loading: true, counts: {}, f: { view: 'open', channel: '', team: '', label: '', assignee: '', priority: '', q: '', sort: 'new', kind: '', ...cfg.filters }, views: cfg.views, picked: [],
    // percakapan aktif
    c: null, msgs: [], id: cfg.open || null, detail: false, pane: 'chat', opening: false,
    // penulisan
    text: '', mode: 'reply', files: [], reply: null, sending: false, opts: [], showOpts: false, when: '', slash: null, slashIdx: 0, canned: cfg.canned, macros: cfg.macros, agents: cfg.agents, meta: cfg.meta,
    suggestion: null, thinking: '', rec: null, recSec: 0, undo: null, drafts: {}, others: [], tplOpen: false, formOpen: false, tpl: null, tplVars: [],
    make: { type: '', title: '', value: '', due_at: '', items: [] },
    products: cfg.products, close: { category: '', note: '' },

    init() {
        this.muat();
        if (this.id) this.buka(this.id);
        this._t = setInterval(() => document.hidden || this.sinkron(), 3500);
        addEventListener('popstate', () => { const id = new URLSearchParams(location.search).get('c'); id ? this.buka(+id, false) : (this.id = null, this.c = null); });
        document.addEventListener('visibilitychange', () => document.hidden || this.sinkron());
        addEventListener('keydown', (e) => this.kunci(e));
    },
    destroy() { clearInterval(this._t); },
    kunci(e) {
        if (['INPUT', 'TEXTAREA', 'SELECT'].includes(document.activeElement?.tagName) || e.ctrlKey || e.metaKey || e.altKey) return;
        const i = this.list.findIndex((x) => x.id === this.id);
        if (e.key === 'j' && this.list[i + 1]) this.buka(this.list[i + 1].id);
        else if (e.key === 'k' && this.list[i - 1]) this.buka(this.list[i - 1].id);
        else if (e.key === 'r' && this.c) { e.preventDefault(); this.mode = 'reply'; this.$refs.box?.focus(); }
        else if (e.key === 'n' && this.c) { e.preventDefault(); this.mode = 'note'; this.$refs.box?.focus(); }
        else if (e.key === 'e' && this.c) this.aksi(this.c.status === 'resolved' ? 'reopen' : 'resolve');
        else if (e.key === 'a' && this.c) this.aksi('assign', cfg.me);
    },
    qs(extra = {}) { return new URLSearchParams(Object.entries({ ...this.f, ...extra }).filter(([, v]) => v !== '' && v != null)).toString(); },
    async muat(reset = true) {
        if (reset) { this.page = 1; this.loading = true; }
        try {
            const d = await api(`${base}/daftar?${this.qs({ page: this.page })}`);
            this.list = reset ? d.items : [...this.list, ...d.items];
            this.more = d.more; this.counts = d.counts;
            dispatchEvent(new CustomEvent('jumlah-tunggu', { detail: d.counts.unread }));
        } catch (e) { kabar(e.message, true); }
        this.loading = false;
    },
    pilihTampilan(v) { this.f = { ...this.f, channel: '', team: '', label: '', assignee: '', priority: '', kind: '', ...(typeof v === 'string' ? { view: v } : v.filters) }; this.picked = []; this.muat(); },
    async simpanTampilan() { const name = prompt('Nama tampilan ini'); if (!name) return; try { this.views.push(await api(`${base}/tampilan`, 'POST', { name, filters: this.f })); kabar('Tampilan disimpan'); } catch (e) { kabar(e.message, true); } },
    async hapusTampilan(v) { await api(`${base}/tampilan/${v.id}`, 'DELETE'); this.views = this.views.filter((x) => x.id !== v.id); },
    async sinkron() {
        if (this._busy) return;
        this._busy = true;
        try {
            const last = this.msgs.at(-1)?.id || 0;
            const d = await api(`${base}/daftar?${this.qs({ page: 1, open: this.id || '', after: last, typing: this.text && this.id ? 1 : '', limit: this.page * 30 })}`);
            const before = this.counts.unread;
            this.list = d.items; this.counts = d.counts; this.more = d.more;
            if (d.counts.unread > before) this.bunyi();
            dispatchEvent(new CustomEvent('jumlah-tunggu', { detail: d.counts.unread }));
            if (d.open && this.c && d.open.id === this.id) {
                this.others = d.open.others; this.c.typing = d.open.typing;
                const turun = this.diBawah();
                d.open.changed.forEach((m) => { const i = this.msgs.findIndex((x) => x.id === m.id); i >= 0 ? (this.msgs[i] = m) : this.msgs.push(m); });
                Object.assign(this.c, d.open.c);
                if (d.open.changed.length && turun) this.gulung();
            }
        } catch { /* coba lagi pada putaran berikutnya */ }
        this._busy = false;
    },
    bunyi() {
        if (localStorage.bunyi === 'mati') return;
        try { const x = new AudioContext(), o = x.createOscillator(), g = x.createGain(); o.frequency.value = 740; g.gain.setValueAtTime(0.06, x.currentTime); g.gain.exponentialRampToValueAtTime(0.0001, x.currentTime + 0.25); o.connect(g).connect(x.destination); o.start(); o.stop(x.currentTime + 0.25); } catch { /* browser menolak suara sebelum ada klik */ }
    },
    async buka(id, push = true) {
        if (this.id) this.drafts[this.id] = this.text;
        this.id = id; this.pane = 'chat'; this.opening = true; this.suggestion = null; this.reply = null; this.files = []; this.showOpts = false; this.opts = []; this.when = ''; this.tplOpen = false; this.formOpen = false; this.slash = null;
        this.text = this.drafts[id] || ''; this.mode = 'reply';
        if (push) history.pushState({}, '', `${base}?c=${id}`);
        try {
            const d = await api(`${base}/${id}`);
            if (this.id !== id) return;
            this.c = d.c; this.msgs = d.messages; this.others = [];
            const l = this.list.find((x) => x.id === id); if (l) l.unread = 0;
            this.gulung();
        } catch (e) { kabar(e.message, true); this.id = null; }
        this.opening = false;
    },
    tutup() { this.id = null; this.c = null; history.pushState({}, '', base); },
    diBawah() { const e = this.$refs.thread; return !e || e.scrollHeight - e.scrollTop - e.clientHeight < 160; },
    gulung() { this.$nextTick(() => { const e = this.$refs.thread; if (e) e.scrollTop = e.scrollHeight; }); },

    // ------------------------------------------------ menulis
    ketik() {
        const m = this.text.match(/^\/(\S*)$/);
        this.slash = m ? this.canned.filter((x) => (x.shortcut + ' ' + x.title).toLowerCase().includes(m[1].toLowerCase())).slice(0, 8) : null;
        this.slashIdx = 0;
        const b = this.$refs.box; b.style.height = 'auto'; b.style.height = Math.min(b.scrollHeight, 220) + 'px';
    },
    tombol(e) {
        if (this.slash?.length) {
            if (e.key === 'ArrowDown') { e.preventDefault(); this.slashIdx = (this.slashIdx + 1) % this.slash.length; return; }
            if (e.key === 'ArrowUp') { e.preventDefault(); this.slashIdx = (this.slashIdx + this.slash.length - 1) % this.slash.length; return; }
            if (e.key === 'Enter' || e.key === 'Tab') { e.preventDefault(); this.pakaiCepat(this.slash[this.slashIdx]); return; }
            if (e.key === 'Escape') { this.slash = null; return; }
        }
        if (e.key === 'Enter' && !e.shiftKey && matchMedia('(pointer: fine)').matches) { e.preventDefault(); this.kirim(); }
    },
    pakaiCepat(x) { this.text = this.isi(x.body); this.slash = null; this.$nextTick(() => { this.$refs.box.focus(); this.ketik(); }); },
    isi(t) { const c = this.c?.contact || {}; return t.replace(/\{\{\s*nama_depan\s*\}\}/g, (c.name || '').split(' ')[0]).replace(/\{\{\s*nama\s*\}\}/g, c.name || '').replace(/\{\{\s*agen\s*\}\}/g, cfg.meName).replace(/\{\{\s*bisnis\s*\}\}/g, cfg.business); },
    emoji(x) { this.text += x; this.$refs.box.focus(); },
    async unggah(list) {
        for (const file of list) {
            const f = new FormData(); f.append('file', file);
            this.thinking = 'unggah';
            try { this.files.push(await api(`${base}/unggah`, 'POST', f)); } catch (e) { kabar(e.message, true); }
        }
        this.thinking = '';
    },
    tempel(e) { const f = [...(e.clipboardData?.files || [])]; if (f.length) { e.preventDefault(); this.unggah(f); } },
    async rekam() {
        if (this.rec) { this.rec.stop(); return; }
        try {
            const s = await navigator.mediaDevices.getUserMedia({ audio: true });
            const type = ['audio/ogg;codecs=opus', 'audio/mp4', 'audio/webm'].find((t) => MediaRecorder.isTypeSupported(t)) || '';
            const r = new MediaRecorder(s, type ? { mimeType: type } : {}); const parts = [];
            r.ondataavailable = (e) => parts.push(e.data);
            r.onstop = () => { s.getTracks().forEach((t) => t.stop()); clearInterval(this._r); this.rec = null; const ext = r.mimeType.includes('ogg') ? 'ogg' : r.mimeType.includes('mp4') ? 'm4a' : 'webm'; this.unggah([new File(parts, `pesan-suara.${ext}`, { type: r.mimeType })]); };
            r.start(); this.rec = r; this.recSec = 0; this._r = setInterval(() => ++this.recSec >= 300 && r.stop(), 1000);
        } catch { kabar('Mikrofon tidak bisa dipakai. Izinkan di browser.', true); }
    },
    async kirim() {
        const text = this.text.trim();
        if ((!text && !this.files.length) || this.sending || !this.c) return;
        const options = this.opts.map((o) => o.trim()).filter(Boolean);
        const body = { mode: this.mode, body: text, attachments: this.files, reply_to_id: this.reply?.id || null, options, scheduled_at: this.when || null };
        const id = this.id;
        this.text = ''; this.files = []; this.reply = null; this.opts = []; this.showOpts = false; this.when = ''; this.suggestion = null; this.$nextTick(() => this.ketik());
        const go = async () => {
            this.undo = null; this.sending = true;
            try { const d = await api(`${base}/${id}/pesan`, 'POST', body); if (this.id === id) { d.messages.forEach((m) => this.msgs.some((x) => x.id === m.id) || this.msgs.push(m)); Object.assign(this.c, d.c); this.gulung(); } setTimeout(() => this.sinkron(), 900); }
            catch (e) { kabar(e.message, true); if (this.id === id && !this.text) { this.text = body.body; this.files = body.attachments; } }
            this.sending = false;
        };
        const wait = Number(cfg.undo || 0);
        if (wait && this.mode === 'reply' && !body.scheduled_at) { const t = setTimeout(go, wait * 1000); this.undo = { text: text || 'Lampiran', batal: () => { clearTimeout(t); this.undo = null; if (this.id === id) { this.text = body.body; this.files = body.attachments; } }, langsung: () => { clearTimeout(t); go(); } }; }
        else go();
    },
    async kirimTemplate() {
        try { const d = await api(`${base}/${this.id}/pesan`, 'POST', { mode: 'template', template_id: this.tpl.id, vars: this.tplVars }); this.msgs.push(...d.messages); Object.assign(this.c, d.c); this.tplOpen = false; this.gulung(); setTimeout(() => this.sinkron(), 900); } catch (e) { kabar(e.message, true); }
    },
    async kirimForm(f) {
        try { const d = await api(`${base}/${this.id}/pesan`, 'POST', { mode: 'form', form_id: f.id }); this.msgs.push(...d.messages); Object.assign(this.c, d.c); this.formOpen = false; this.gulung(); setTimeout(() => this.sinkron(), 900); } catch (e) { kabar(e.message, true); }
    },
    pilihTemplate(t) { this.tpl = t; this.tplVars = Array.from({ length: t.vars }, (_, i) => this.isi(t.examples?.[i] || (i === 0 ? '{{nama_depan}}' : ''))); },
    tplPreview() { return (this.tpl?.body || '').replace(/\{\{(\d+)\}\}/g, (_, n) => this.tplVars[n - 1] || `{{${n}}}`); },

    // ------------------------------------------------ aksi
    async aksi(type, value = null, extra = {}) {
        try {
            const d = await api(`${base}/${this.id}/aksi`, 'POST', { type, value, ...extra });
            if (d.c) Object.assign(this.c, d.c);
            if (d.messages) d.messages.forEach((m) => { const n = this.msgs.findIndex((x) => x.id === m.id); if (n < 0) this.msgs.push(m); else this.msgs[n] = m; });
            if (d.text) kabar(d.text);
            this.gulung(); this.muat();
            if (d.next && cfg.autoNext) this.berikutnya();
        } catch (e) { kabar(e.message, true); }
    },
    selesai() { cfg.askClose ? window.bukaModal('tutup-chat') : this.aksi('resolve'); },
    tutupChat() { window.dispatchEvent(new CustomEvent('tutup')); this.aksi('resolve', null, { closing_category: this.close.category, closing_note: this.close.note }); this.close = { category: '', note: '' }; },
    berikutnya() { const n = this.list.find((x) => x.id !== this.id && x.unread > 0) || this.list.find((x) => x.id !== this.id); n ? this.buka(n.id) : this.tutup(); },
    async makro(m) { try { const d = await api(`${base}/${this.id}/makro/${m.id}`, 'POST'); kabar(d.text); this.buka(this.id, false); } catch (e) { kabar(e.message, true); } },
    async massal(type, value = null) { if (!this.picked.length) return; try { const d = await api(`${base}/massal`, 'POST', { ids: this.picked, type, value }); kabar(d.text); this.picked = []; this.muat(); if (this.id) this.buka(this.id, false); } catch (e) { kabar(e.message, true); } },
    async bantu(kind) {
        this.thinking = kind;
        try {
            const d = await api(`${base}/${this.id}/bantu`, 'POST', { kind });
            if (kind === 'suggest') { this.suggestion = d; if (!d.text) kabar(d.note || 'Belum ada saran', true); }
            if (kind === 'summary') { this.c.summary = d.text; this.detail = true; }
        } catch (e) { kabar(e.message, true); }
        this.thinking = '';
    },
    async poles(mode) { if (!this.text.trim()) return kabar('Tulis dulu pesannya', true); this.thinking = 'poles'; try { this.text = (await api(`${base}/poles`, 'POST', { text: this.text, mode })).text; } catch (e) { kabar(e.message, true); } this.thinking = ''; this.$nextTick(() => this.ketik()); },
    async reaksi(m, emoji) { try { const d = await api(`${base}/${this.id}/reaksi`, 'POST', { message_id: m.id, emoji }); m.reactions = d.reactions; } catch (e) { kabar(e.message, true); } },
    async ulang(m) { try { Object.assign(m, (await api(`${base}/pesan/${m.id}/ulang`, 'POST')).message); setTimeout(() => this.sinkron(), 1200); } catch (e) { kabar(e.message, true); } },
    async batalJadwal(m) { try { await api(`${base}/pesan/${m.id}`, 'DELETE'); this.msgs = this.msgs.filter((x) => x.id !== m.id); kabar('Pesan terjadwal dibatalkan'); } catch (e) { kabar(e.message, true); } },
    bukaBuat(type) { this.make = { type, title: type === 'ticket' ? (this.msgs.filter((m) => m.dir === 'in').at(-1)?.text || '').slice(0, 80) : type === 'deal' ? 'Penjualan ' + this.c.contact.name : '', value: '', due_at: '', priority: 'normal', items: [{ id: '', qty: 1 }], address: this.c.contact.address || '' }; window.bukaModal('buat-dari-chat'); },
    async buat() { try { const d = await api(`${base}/${this.id}/buat`, 'POST', this.make); window.dispatchEvent(new CustomEvent('tutup')); kabar(d.text); this.buka(this.id, false); } catch (e) { kabar(e.message, true); } },
    async simpanKontak(field, value) { try { const d = await api(`${base}/${this.id}/aksi`, 'POST', { type: 'contact', field, value }); Object.assign(this.c, d.c); kabar('Tersimpan'); } catch (e) { kabar(e.message, true); } },
    async putuskan(a, ok) { try { const d = await api(`/app/ai/tindakan/${a.id}`, 'POST', { approve: ok }); kabar(d.text); this.buka(this.id, false); } catch (e) { kabar(e.message, true); } },
    sisaJendela() {
        if (!this.c?.window) return null;
        const ms = new Date(this.c.window) - Date.now();
        if (ms <= 0) return { tutup: true, text: 'Jendela balas habis' };
        const h = Math.floor(ms / 36e5), m = Math.floor((ms % 36e5) / 6e4);
        return { tutup: false, dekat: ms < 72e5, text: `Sisa ${h ? h + ' j ' : ''}${m} mnt` };
    },
    sisa(iso) { const ms = new Date(iso) - Date.now(); const a = Math.abs(ms), h = Math.floor(a / 36e5), m = Math.floor((a % 36e5) / 6e4); return (ms < 0 ? 'Telat ' : '') + (h > 48 ? Math.floor(h / 24) + ' hr' : h ? h + ' j ' + m + ' mnt' : m + ' mnt'); },
    tandai(t) { const e = (t || '').replace(/[&<>"]/g, (x) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' })[x]); return e.replace(/https?:\/\/[^\s<]+/g, (u) => `<a href="${u}" target="_blank" rel="noopener nofollow" class="underline">${u}</a>`).replace(/(^|\s)@([\p{L}\p{N}._-]+)/gu, '$1<b>@$2</b>'); },
    rp: rupiah,
});

/** Simulator pelanggan untuk mencoba kanal demo. */
export const simulator = (cfg) => ({
    channel: cfg.channel, who: cfg.who, name: 'Budi Santoso', phone: '081298765432', text: '', msgs: [], busy: false, ad: false,
    init() { this.muat(); this._t = setInterval(() => document.hidden || this.muat(), 2500); this.$watch('channel', () => { this.msgs = []; this.muat(); }); },
    destroy() { clearInterval(this._t); },
    async muat() { try { const d = await api(`${cfg.url}/pesan?channel=${this.channel}&who=${encodeURIComponent(this.who)}&phone=${encodeURIComponent(this.phone)}&name=${encodeURIComponent(this.name)}`); const n = this.msgs.length; this.msgs = d.messages; if (d.messages.length !== n) this.$nextTick(() => (this.$refs.t.scrollTop = 1e6)); } catch { /* coba lagi */ } },
    async kirim(choice = null) {
        const text = choice ? choice.title : this.text.trim();
        if (!text) return;
        this.busy = true; this.text = '';
        try { await api(cfg.url, 'POST', { channel: this.channel, who: this.who, name: this.name, phone: this.phone, text, choice: choice?.id || null, ad: this.ad }); await this.muat(); } catch (e) { kabar(e.message, true); }
        this.busy = false;
    },
    form: null, jawab: {}, hal: 0,
    bukaForm(f) { this.form = f; this.jawab = Object.fromEntries(f.fields.map((x) => [x.key, x.type === 'multi' ? [] : x.type === 'checkbox' ? false : ''])); this.hal = 0; window.bukaModal('isi-formulir'); },
    get halaman() { return [...new Set((this.form?.fields || []).map((x) => x.page || 1))].sort((a, b) => a - b); },
    async kirimForm() {
        if (this.hal < this.halaman.length - 1) { this.hal++; return; }
        try { await api(cfg.url, 'POST', { channel: this.channel, who: this.who, name: this.name, phone: this.phone, text: 'Formulir', form: this.jawab, form_token: this.form.token }); window.dispatchEvent(new CustomEvent('tutup')); await this.muat(); } catch (e) { kabar(e.message, true); }
    },
    baru() { this.who = 'sim-' + Math.random().toString(36).slice(2, 8); this.name = ['Sari Wulandari', 'Andi Pratama', 'Dewi Lestari', 'Rizky Maulana', 'Putri Ayu'][Math.floor(Math.random() * 5)]; this.phone = '0812' + Math.floor(1e7 + Math.random() * 9e7); this.msgs = []; this.muat(); },
});
