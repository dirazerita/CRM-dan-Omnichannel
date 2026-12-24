import { api, kabar } from './core.js';

const LEBAR = 216; // 13.5rem

/** Penyusun alur bot: simpul di kanvas, sambungan ditarik dari titik di sisi kanan. */
export const flowBuilder = (cfg) => ({
    nodes: cfg.graph.nodes.map((n) => ({ ...n, data: { ...(Array.isArray(n.data) ? {} : n.data) } })), edges: cfg.graph.edges || [], types: cfg.types, meta: cfg.meta, stats: Array.isArray(cfg.stats) ? {} : cfg.stats, issues: cfg.issues, categories: cfg.categories,
    sel: null, zoom: 1, drag: null, wire: null, dirty: false, saving: false, tick: 0, adding: false,
    init() {
        this.$nextTick(() => { this.tick++; if (innerWidth < 640) this.zoom = 0.7; });
        this.$watch('nodes', () => { this.ubah(); this.$nextTick(() => this.tick++); });
        this.$watch('zoom', () => this.$nextTick(() => this.tick++));
        this.$watch('edges', () => this.$nextTick(() => this.tick++));
        addEventListener('beforeunload', (e) => { if (this.dirty) e.preventDefault(); });
    },
    get node() { return this.nodes.find((n) => n.id === this.sel); },
    get size() { return { w: Math.max(1200, ...this.nodes.map((n) => n.x + LEBAR + 300)), h: Math.max(700, ...this.nodes.map((n) => n.y + 400)) }; },
    ubah() { this.dirty = true; clearTimeout(this._t); this._t = setTimeout(() => this.simpan(), 1500); },
    ports(n) {
        if (['handoff', 'end', 'jump'].includes(n.type)) return [];
        if (['condition', 'hours', 'split', 'http'].includes(n.type)) return [['yes', { split: 'A', http: 'Berhasil', hours: 'Buka' }[n.type] || 'Ya'], ['no', { split: 'B', http: 'Gagal', hours: 'Tutup' }[n.type] || 'Tidak']];
        if (n.type === 'buttons') return [...(n.data.options || []).map((o, i) => ['opt' + i, o || 'Pilihan ' + (i + 1)]), ['else', 'Jawaban lain']];
        return [['out', '']];
    },
    ringkas(n) {
        const d = n.data;
        const nama = (list, v) => Object.entries(this.meta.lists[list] || {}).find(([k]) => String(k) === String(v))?.[1];
        return { start: 'Awal alur', condition: d.field ? `${this.meta.fields[d.field]?.[0] || ''} ${d.value || ''}` : 'Atur syaratnya', hours: 'Sedang jam kerja?', split: (d.percent ?? 50) + '% ke A', action: this.meta.actions[d.action]?.[0] || 'Pilih aksi', http: d.url || 'Isi alamat API', ai: 'AI melanjutkan percakapan', delay: 'Tunggu ' + (d.minutes || 0) + ' menit', jump: nama('flow', d.flow_id) || 'Pilih alur' }[n.type] ?? (d.text || 'Belum diisi');
    },
    ikon(t) { return { start: 'play', message: 'message-square', buttons: 'list', question: 'circle-help', products: 'package', condition: 'git-branch', hours: 'clock', split: 'percent', action: 'zap', http: 'webhook', ai: 'bot', delay: 'timer', jump: 'corner-down-right', handoff: 'user-round', end: 'flag' }[t]; },
    tambah(type) {
        const box = this.$refs.kanvas, id = 'n' + Date.now().toString(36);
        const x = Math.round((box.scrollLeft + box.clientWidth / 2) / this.zoom - LEBAR / 2), y = Math.round((box.scrollTop + box.clientHeight / 3) / this.zoom);
        const data = { message: { text: '' }, buttons: { text: '', options: ['Pilihan 1', 'Pilihan 2'] }, question: { text: '', save_to: 'jawaban' }, condition: { field: 'message', op: 'contains', value: '' }, split: { percent: 50 }, action: { action: 'add_tag', value: '' }, http: { method: 'GET', url: '' }, delay: { minutes: 5 }, handoff: { text: 'Baik, saya sambungkan ke tim kami.' } }[type] || {};
        const from = this.node, free = from && this.ports(from).find(([p]) => !this.edges.some((e) => e.from === from.id && e.port === p));
        const at = from && free ? { x: from.x + 310, y: from.y } : { x, y };
        while (this.nodes.some((n) => Math.abs(n.x - at.x) < 60 && Math.abs(n.y - at.y) < 60)) at.y += 150;
        this.nodes.push({ id, type, ...at, data });
        if (from && free) this.edges.push({ from: from.id, port: free[0], to: id });
        this.sel = id; this.adding = false;
    },
    hapus(id) { this.nodes = this.nodes.filter((n) => n.id !== id); this.edges = this.edges.filter((e) => e.from !== id && e.to !== id); this.sel = null; },
    salinSimpul() { const n = this.node, id = 'n' + Date.now().toString(36); this.nodes.push({ id, type: n.type, x: n.x + 40, y: n.y + 60, data: JSON.parse(JSON.stringify(n.data)) }); this.sel = id; },
    lepas(e) { this.edges = this.edges.filter((x) => x !== e); this.ubah(); },
    hapusOpsi(i) {
        const n = this.node; n.data.options.splice(i, 1);
        this.edges = this.edges.filter((e) => !(e.from === n.id && e.port === 'opt' + i)).map((e) => { const m = e.from === n.id && /^opt(\d+)$/.exec(e.port); return m && +m[1] > i ? { ...e, port: 'opt' + (m[1] - 1) } : e; });
    },
    titik(e) { const r = this.$refs.isi.getBoundingClientRect(); return { x: (e.clientX - r.left) / this.zoom, y: (e.clientY - r.top) / this.zoom }; },
    pegang(e, n) { if (e.target.closest('.port, button')) return; const p = this.titik(e); this.drag = { n, dx: p.x - n.x, dy: p.y - n.y, moved: false }; e.preventDefault(); },
    tarik(e, n, port) { const p = this.titik(e); this.wire = { from: n.id, port, ...p }; e.preventDefault(); e.stopPropagation(); },
    gerak(e) {
        if (this.drag) { const p = this.titik(e), d = this.drag; const x = Math.max(0, Math.round((p.x - d.dx) / 10) * 10), y = Math.max(0, Math.round((p.y - d.dy) / 10) * 10); if (x !== d.n.x || y !== d.n.y) { d.n.x = x; d.n.y = y; d.moved = true; } }
        if (this.wire) Object.assign(this.wire, this.titik(e));
        if (this.geser) { this.$refs.kanvas.scrollLeft = this.geser.l - (e.clientX - this.geser.x); this.$refs.kanvas.scrollTop = this.geser.t - (e.clientY - this.geser.y); }
    },
    lepasTangan(e) {
        if (this.drag && !this.drag.moved) this.sel = this.drag.n.id;
        if (this.wire) {
            const to = document.elementFromPoint(e.clientX, e.clientY)?.closest('[data-node]')?.dataset.node;
            if (to && to !== this.wire.from && this.nodes.find((n) => n.id === to)?.type !== 'start') { this.edges = [...this.edges.filter((x) => !(x.from === this.wire.from && x.port === this.wire.port)), { from: this.wire.from, port: this.wire.port, to }]; this.ubah(); }
        }
        this.drag = this.wire = this.geser = null;
    },
    mulaiGeser(e) { if (e.target.closest('[data-node], [data-garis]') || e.pointerType === 'touch') return; this.sel = null; const k = this.$refs.kanvas; this.geser = { x: e.clientX, y: e.clientY, l: k.scrollLeft, t: k.scrollTop }; },
    asal(from, port) {
        const el = this.$refs.isi?.querySelector(`[data-node="${from}"] [data-port="${port}"]`), n = this.nodes.find((x) => x.id === from);
        if (!n) return { x: 0, y: 0 };
        if (!el) return { x: n.x + LEBAR, y: n.y + 24 };
        const box = this.$refs.isi.getBoundingClientRect(), r = el.getBoundingClientRect();
        return { x: (r.left + r.width / 2 - box.left) / this.zoom, y: (r.top + r.height / 2 - box.top) / this.zoom };
    },
    garis(e) {
        void this.tick; void this.zoom;
        const n = this.nodes.find((x) => x.id === e.from); void n?.x; void n?.y;
        const a = this.asal(e.from, e.port), t = e.to && this.nodes.find((x) => x.id === e.to), b = t ? { x: t.x, y: t.y + 24 } : e, c = Math.max(50, Math.abs(b.x - a.x) / 2);
        return `M${a.x},${a.y} C${a.x + c},${a.y} ${b.x - c},${b.y} ${b.x},${b.y}`;
    },
    masalah(id) { return this.issues.filter((i) => i.node === id); },
    async simpan() {
        clearTimeout(this._t); this.saving = true;
        try { const r = await api(cfg.save, 'PUT', { graph: { nodes: this.nodes, edges: this.edges } }); this.issues = r.issues; this.dirty = false; } catch (e) { kabar(e.message, true); }
        this.saving = false;
    },
    async terbit(e) { e.preventDefault(); await this.simpan(); if (!this.dirty) { const bad = this.issues.find((i) => i.level === 'error'); if (bad) { this.sel = bad.node; return kabar(bad.text, true); } e.target.submit(); } },
});
