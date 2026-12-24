import { api } from './core.js';

/** Isi jendela live chat. Token pengunjung disimpan di peramban supaya percakapannya berlanjut. */
export const widget = (cfg) => ({
    ...cfg, token: null, rows: [], text: '', name: '', phone: '', known: false, shown: window.parent === window, busy: false, agent: null, resolved: false, rated: false, score: 0, page: {}, unread: 0, error: '',
    get key() { return 'crm-chat-' + cfg.id; },
    get last() { return this.rows.length ? this.rows[this.rows.length - 1].id : 0; },
    get ask() { return !this.known && !this.rows.length && this.prechat !== 'none'; },
    get options() { const m = this.rows[this.rows.length - 1]; return m?.dir === 'out' ? m.options : []; },
    async init() {
        addEventListener('message', (e) => { if (e.source !== window.parent || !e.data?.crm) return; const d = e.data; if (d.page) this.page = { page: d.page.slice(0, 500), title: (d.title || '').slice(0, 190), referrer: (d.referrer || '').slice(0, 500) }; if (d.open !== undefined) { this.shown = d.open; this.unread = 0; if (d.open) this.bawah(); } });
        this.parent({ ready: 1, color: cfg.color, side: cfg.side, proactive: cfg.proactive, delay: cfg.delay });
        await new Promise((r) => setTimeout(r, 60));
        let saved = null; try { saved = localStorage[this.key]; } catch { /* penyimpanan diblokir peramban */ }
        try { const r = await api(cfg.base + '/mulai', 'POST', { token: saved, ...this.page }); this.token = r.token; this.known = r.known; try { localStorage[this.key] = r.token; } catch { /* abaikan */ } this.terima(r, true); } catch (e) { this.error = 'Chat belum bisa dibuka. Muat ulang halaman ini.'; return; }
        this.putar();
    },
    parent(d) { if (window.parent !== window) window.parent.postMessage({ crm: 1, ...d }, '*'); },
    putar() { clearTimeout(this._t); this._t = setTimeout(async () => { try { this.terima(await api(cfg.base + '/sinkron', 'POST', { token: this.token, after: this.last, typing: this.text.slice(0, 500), seen: this.shown, ...this.page })); } catch { /* dicoba lagi di putaran berikutnya */ } this.putar(); }, document.hidden ? 15000 : this.shown ? 3000 : 8000); },
    terima(r, first = false) {
        const baru = r.messages.filter((m) => m.id > this.last);
        this.rows.push(...baru); this.agent = r.agent; this.resolved = r.resolved; this.rated = r.rated;
        const masuk = baru.filter((m) => m.dir === 'out');
        if (!first && !this.shown && masuk.length) { this.unread += masuk.length; this.parent({ unread: this.unread, text: masuk[masuk.length - 1].text?.slice(0, 120) }); }
        if (baru.length) this.bawah();
    },
    bawah() { this.$nextTick(() => { const l = this.$refs.log; if (l) l.scrollTop = l.scrollHeight; }); },
    async kirim(choice = null) {
        const text = choice ? choice.title : this.text.trim();
        if (!text || this.busy) return;
        if (this.ask && this.prechat === 'required' && (!this.name.trim() || !/\d{8,}/.test(this.phone.replace(/\D/g, '')))) return (this.error = 'Isi nama dan nomor WhatsApp dulu.');
        this.error = ''; this.busy = true;
        try { const r = await api(cfg.base + '/kirim', 'POST', { token: this.token, text, choice: choice?.id, name: this.name || null, phone: this.phone || null, after: this.last }); if (!choice) this.text = ''; this.known = true; this.terima(r); } catch (e) { this.error = e.message; }
        this.busy = false; this.$nextTick(() => this.$refs.isi?.focus());
    },
    async berkas(e) {
        const f = e.target.files[0]; if (!f) return;
        const b = new FormData(); b.append('token', this.token); b.append('file', f); b.append('after', this.last); this.busy = true; this.error = '';
        try { this.terima(await api(cfg.base + '/berkas', 'POST', b)); } catch (x) { this.error = x.message; }
        e.target.value = ''; this.busy = false;
    },
    async nilai(n) { this.score = n; try { await api(cfg.base + '/nilai', 'POST', { token: this.token, score: n }); this.rated = true; } catch (e) { this.error = e.message; } },
    tautan(t) { const d = document.createElement('div'); d.textContent = t || ''; return d.innerHTML.replace(/https?:\/\/[^\s<]+/g, (u) => `<a href="${u.replace(/"/g, '&quot;')}" target="_blank" rel="noopener" class="underline">${u}</a>`); },
});

