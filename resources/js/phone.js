import { api, kabar } from './core.js';

const ICE = [{ urls: 'stun:stun.l.google.com:19302' }];
const jam = (s) => `${String(Math.floor(s / 60)).padStart(2, '0')}:${String(Math.floor(s % 60)).padStart(2, '0')}`;

/** Tunggu semua kandidat jaringan terkumpul, karena SDP dikirim sekali saja. */
const lengkap = (pc) => new Promise((ok) => {
    if (pc.iceGatheringState === 'complete') return ok();
    const t = setTimeout(ok, 3000);
    pc.addEventListener('icegatheringstatechange', () => { if (pc.iceGatheringState === 'complete') { clearTimeout(t); ok(); } });
});

/** Sambungan suara WebRTC antara browser ini dan pihak lain (Meta, atau halaman latihan). */
class Suara {
    async buka(remoteOffer = null) {
        try { this.mic = await navigator.mediaDevices.getUserMedia({ audio: { echoCancellation: true, noiseSuppression: true } }); } catch { throw new Error('Mikrofon belum diizinkan. Klik ikon gembok di alamat situs, lalu izinkan mikrofon.'); }
        this.pc = new RTCPeerConnection({ iceServers: ICE });
        this.mic.getTracks().forEach((t) => this.pc.addTrack(t, this.mic));
        this.out = new Audio();
        this.out.autoplay = true;
        this.pc.ontrack = (e) => { this.remote = e.streams[0] || new MediaStream([e.track]); this.out.srcObject = this.remote; this.out.play().catch(() => {}); };
        if (remoteOffer) await this.pc.setRemoteDescription({ type: 'offer', sdp: remoteOffer });
        await this.pc.setLocalDescription(remoteOffer ? await this.pc.createAnswer() : await this.pc.createOffer());
        await lengkap(this.pc);
        return this.pc.localDescription.sdp;
    }
    jawaban(sdp) { return this.pc.signalingState === 'have-local-offer' ? this.pc.setRemoteDescription({ type: 'answer', sdp }) : null; }
    bisu(on) { this.mic?.getAudioTracks().forEach((t) => (t.enabled = !on)); }
    /** Rekam kedua suara menjadi satu berkas. */
    rekam() {
        if (!this.remote || !window.MediaRecorder || this.rec) return;
        const ctx = (this.ctx = new AudioContext()), dest = ctx.createMediaStreamDestination();
        [this.mic, this.remote].forEach((s) => ctx.createMediaStreamSource(s).connect(dest));
        this.bagian = [];
        this.rec = new MediaRecorder(dest.stream, { audioBitsPerSecond: 32000 });
        this.rec.ondataavailable = (e) => e.data.size && this.bagian.push(e.data);
        this.rec.start(2000);
    }
    async tutup() {
        let file = null;
        if (this.rec && this.rec.state !== 'inactive') {
            await new Promise((ok) => { this.rec.onstop = ok; this.rec.stop(); });
            if (this.bagian.length) file = new Blob(this.bagian, { type: (this.rec.mimeType || 'audio/webm').split(';')[0] });
        }
        this.mic?.getTracks().forEach((t) => t.stop());
        this.pc?.close();
        this.ctx?.close();
        return file;
    }
}

/** Nada dering tanpa berkas suara. */
const dering = () => {
    let ctx, t;
    const bunyi = () => {
        try {
            ctx ??= new AudioContext();
            [0, 0.45].forEach((d) => {
                const o = ctx.createOscillator(), g = ctx.createGain();
                o.frequency.value = 520; o.connect(g); g.connect(ctx.destination);
                g.gain.setValueAtTime(0.0001, ctx.currentTime + d); g.gain.exponentialRampToValueAtTime(0.12, ctx.currentTime + d + 0.03); g.gain.exponentialRampToValueAtTime(0.0001, ctx.currentTime + d + 0.35);
                o.start(ctx.currentTime + d); o.stop(ctx.currentTime + d + 0.4);
            });
        } catch { /* browser belum mengizinkan suara */ }
    };
    return { mulai() { if (!t) { bunyi(); t = setInterval(bunyi, 2500); } }, berhenti() { clearInterval(t); t = null; } };
};

export const telepon = (init) => ({
    mode: init.mode, open: false, ringing: [], cur: null, waiting: 0, wrap: 0, muted: false, detik: 0, keypad: false, alih: null, hangat: true, nomor: '', akhir: null, hasil: { outcome: '', note: '' }, sibuk: false, dtmf: '',
    init() {
        this.bel = dering();
        this.langkah();
        setInterval(() => { if (this.cur?.since) this.detik = Math.max(0, Date.now() / 1000 - this.cur.since); if (this.wrap > 0) this.wrap--; }, 1000);
        addEventListener('telepon', (e) => this.panggil(e.detail));
        addEventListener('telepon-buka', () => { this.open = true; this.$nextTick(() => this.$refs.nomor?.focus()); });
        addEventListener('telepon-wa', (e) => this.panggilWa(e.detail));
        addEventListener('telepon-cek', () => this.muat());
        if ((this.mode === 'browser' || init.app) && init.twilio) this.siapSuara = this.perangkat();
        if (init.app) this.dariAplikasi(init.app);
        addEventListener('beforeunload', (e) => { if (this.cur && this.cur.via === 'browser') e.preventDefault(); });
    },
    get jam() { return jam(this.detik); },
    /** Dibuka dari aplikasi HP: langsung menelepon, atau mengangkat telepon yang berdering di notifikasi. */
    async dariAplikasi(a) {
        this.open = true;
        await this.muat();
        if (this.cur) return;
        // Suara harus sudah terdaftar sebelum menelepon keluar.
        if (a.call) { await this.siapSuara; return this.panggil(a.call); }
        if (a.wa) return this.panggilWa({ conversation_id: a.wa });
        if (!a.pick) return;
        for (let i = 0; i < 12; i++) {
            const r = this.ringing.find((x) => x.leg === a.pick);
            if (!r) return kabar('Telepon ini sudah diterima petugas lain atau sudah ditutup.', true);
            if (r.demo || r.kind === 'whatsapp' || this.masukTwilio) return this.angkat(r);
            await new Promise((ok) => setTimeout(ok, 700));
            await this.muat();
        }
        kabar('Suara belum tersambung. Coba angkat lagi.', true);
    },
    /** Beri tahu aplikasi HP supaya suara tetap jalan saat layar dikunci. */
    lapor() {
        const s = this.cur ? 'bicara' : this.ringing.length ? 'berdering' : 'siap';
        if (s === this.lapor_) return;
        this.lapor_ = s;
        window.CrmHP?.keadaan?.(s);
        window.webkit?.messageHandlers?.crm?.postMessage(s);
    },
    async langkah() {
        if (this.mode !== 'off' || this.cur) await this.muat();
        setTimeout(() => this.langkah(), this.ringing.length || this.cur ? 2000 : 4000);
    },
    async muat() {
        let d;
        try { d = await api('/app/telepon/keadaan'); } catch { return; }
        const lama = this.cur;
        Object.assign(this, { mode: d.mode, ringing: d.ringing, waiting: d.waiting, wrap: d.wrap, cur: d.current });
        // Di HP yang berdering, layar hanya memberi tahu.
        const bunyi = d.ringing.some((r) => r.via === 'browser' && !r.out);
        bunyi ? this.bel.mulai() : this.bel.berhenti();
        if (bunyi || d.current) this.open = true;
        if (d.current?.answer && this.suara) await this.suara.jawaban(d.current.answer);
        if (init.record && this.suara && d.current?.since) this.suara.rekam();
        if (lama && !d.current) this.selesai(lama);
        if (init.app) this.lapor();
    },
    async selesai(c) {
        this.detik = 0; this.muted = false; this.keypad = false; this.alih = null; this.dtmf = '';
        this.akhir = c.role === 'supervisor' ? null : c;
        this.hasil = { outcome: '', note: '' };
        const s = this.suara;
        this.suara = null;
        this.sambungan?.disconnect(); this.sambungan = null;
        const file = await s?.tutup();
        if (file) { const f = new FormData(); f.append('file', file, 'rekaman.webm'); api(`/app/telepon/rekam/${c.uuid}`, 'POST', f).catch((e) => kabar(e.message, true)); }
    },
    async simpanHasil() {
        try {
            const { id } = await api(`/app/telepon/hasil/${this.akhir.uuid}`, 'POST', this.hasil);
            this.akhir = null; kabar('Hasil telepon disimpan');
            if (location.pathname.startsWith('/app/telepon/daftar/')) location.reload();
            return id;
        } catch (e) { kabar(e.message, true); }
    },
    async setMode(m) {
        try {
            if (m === 'browser' || m === 'app') { try { (await navigator.mediaDevices.getUserMedia({ audio: true })).getTracks().forEach((t) => t.stop()); } catch { kabar('Mikrofon belum diizinkan. Telepon tetap menyala, tetapi suara Anda tidak akan terdengar.', true); } }
            const d = await api('/app/telepon/mode', 'POST', { mode: m });
            this.mode = d.mode;
            if ((m === 'browser' || init.app) && init.twilio) this.perangkat(d.token); else { this.device?.destroy(); this.device = null; }
            kabar({ off: 'Telepon dimatikan', browser: 'Siap menerima telepon di browser ini', hp: 'Telepon akan diteruskan ke nomor HP Anda', app: 'Telepon akan berdering di aplikasi ini' }[m]);
            this.muat();
        } catch (e) { kabar(e.message, true); }
    },
    /** Telepon Twilio di browser. */
    async perangkat(token = null) {
        try {
            token ??= (await api('/app/telepon/token', 'POST')).token;
            const { Device } = await import('@twilio/voice-sdk');
            this.device?.destroy();
            this.device = new Device(token, { logLevel: 'error', codecPreferences: ['opus', 'pcmu'] });
            this.device.on('tokenWillExpire', async () => this.device.updateToken((await api('/app/telepon/token', 'POST')).token));
            this.device.on('error', (e) => kabar('Telepon browser: ' + e.message, true));
            this.device.on('incoming', (call) => {
                this.masukTwilio = call;
                call.on('cancel', () => (this.masukTwilio = null));
                call.on('disconnect', () => { this.sambungan = null; this.muat(); });
                // Telepon keluar dan pemantauan dimulai dari tombol di sini, jadi langsung diangkat.
                if (this.menungguSambung) { this.menungguSambung = false; call.accept(); this.sambungan = call; }
                this.muat();
            });
            await this.device.register();
            if (init.app) await api('/app/telepon/siap', 'POST');
        } catch (e) { kabar(e.message, true); }
    },
    async angkat(r) {
        if (this.sibuk) return;
        this.sibuk = true; this.bel.berhenti();
        try {
            if (this.masukTwilio && !r.demo && r.kind === 'phone') { this.sambungan = this.masukTwilio; this.masukTwilio.accept(); this.masukTwilio = null; await new Promise((ok) => setTimeout(ok, 800)); }
            else {
                let sdp = null;
                if (r.offer) {
                    if (r.demo && r.offer === 'latihan') sdp = 'latihan';
                    else { this.suara = new Suara(); try { sdp = await this.suara.buka(r.offer); } catch (e) { this.suara.tutup(); this.suara = null; throw e; } }
                }
                await api(`/app/telepon/angkat/${r.leg}`, 'POST', { sdp });
            }
            this.akhir = null;
        } catch (e) { this.suara?.tutup(); this.suara = null; kabar(e.message, true); }
        this.sibuk = false;
        this.muat();
    },
    async tolak(r) { this.bel.berhenti(); this.masukTwilio?.reject(); this.masukTwilio = null; try { await api(`/app/telepon/tolak/${r.leg}`, 'POST'); } catch (e) { kabar(e.message, true); } this.muat(); },
    async tutup() { try { await api('/app/telepon/tutup', 'POST'); } catch (e) { kabar(e.message, true); } this.muat(); },
    async panggil(d) {
        if (this.cur) return kabar('Anda masih di telepon lain.', true);
        this.open = true; this.akhir = null; this.sibuk = true;
        this.menungguSambung = (this.mode === 'browser' || !!init.app) && init.twilio;
        try { this.cur = { ...(await api('/app/telepon/panggil', 'POST', { contact_id: d.contact_id || null, phone: d.phone || null, target_id: d.target_id || null })), others: [], via: this.mode === 'hp' && !init.app ? 'hp' : 'browser' }; this.nomor = ''; } catch (e) { this.menungguSambung = false; kabar(e.message, true); }
        this.sibuk = false;
        this.muat();
    },
    async panggilWa(d) {
        if (this.cur) return kabar('Anda masih di telepon lain.', true);
        this.open = true; this.akhir = null; this.suara = new Suara();
        let offer;
        try { offer = await this.suara.buka(); } catch (e) { this.suara = null; return kabar(e.message, true); }
        try { await api('/app/telepon/panggil', 'POST', { conversation_id: d.conversation_id, offer }); } catch (e) { this.suara.tutup(); this.suara = null; kabar(e.message, true); }
        this.muat();
    },
    bisukan() { this.muted = !this.muted; this.suara?.bisu(this.muted); this.sambungan?.mute(this.muted); },
    async tahan() { try { await api('/app/telepon/tahan', 'POST', { on: !this.cur.hold }); this.cur.hold = !this.cur.hold; } catch (e) { kabar(e.message, true); } },
    tombol(k) { this.dtmf += k; this.sambungan?.sendDigits(k); this.suara?.pc.getSenders().find((s) => s.dtmf)?.dtmf.insertDTMF(k); },
    async bukaAlih() { this.keypad = false; if (this.alih) return (this.alih = null); try { this.alih = await api('/app/telepon/tujuan'); this.alih.ke = ''; } catch (e) { kabar(e.message, true); } },
    async alihkan(target) {
        try { kabar((await api('/app/telepon/alihkan', 'POST', { target, warm: this.hangat && !target.startsWith('queue:') })).text); this.alih = null; } catch (e) { kabar(e.message, true); }
        this.muat();
    },
});

export const papanTelepon = (b) => ({
    b,
    init() { this.t = setInterval(async () => { if (!document.hidden) try { this.b = await api('/app/telepon/pantau/data'); } catch { /* coba lagi nanti */ } }, 3000); },
    destroy() { clearInterval(this.t); },
    async pantau(c, mode) { try { await api(`/app/telepon/pantau/${c.uuid}`, 'POST', { mode }); kabar({ listen: 'Anda mendengarkan telepon ini', whisper: 'Hanya petugas yang mendengar Anda', talk: 'Anda ikut bicara' }[mode]); dispatchEvent(new Event('telepon-cek')); } catch (e) { kabar(e.message, true); } },
});

const salinan = (x) => JSON.parse(JSON.stringify(x));
export const aturTelepon = (d) => ({
    ...d, key: 0, m: {}, q: {}, n: {},
    menu(id) { this.m = salinan(id ? this.menus[id] : { name: '', greeting: '', closed_greeting: '', fallback: '', options: [{ digit: '1', label: '', target: '' }] }); this.m.options.forEach((o) => (o.target ??= '')); this.m.fallback ??= ''; this.key++; window.bukaModal('menu-suara'); },
    antrean(id) { this.q = salinan(id ? this.queues[id] : { name: '', team_id: '', strategy: 'longest', ring_seconds: 20, max_wait: 180, greeting: '', overflow: 'voicemail', is_active: true }); this.q.team_id ??= ''; this.key++; window.bukaModal('antrean'); },
    nomor(id) { this.n = salinan(id ? this.numbers[id] : { number: '', name: '', entry: '' }); this.n.entry ??= ''; this.key++; window.bukaModal('nomor'); },
});

/** HP pelanggan pada telepon latihan. Membaca TwiML yang sama dengan Twilio. */
export const hpLatihan = () => ({
    dari: '', ke: '', kanal: '', suara: false, uuid: null, lawan: '', status: 'Siap', jam: '', log: [], gather: null, rekam: null, berdering: false, ucap: '', mulai: 0,
    get namaSaya() { return this.$root.querySelector('#hp-dari')?.selectedOptions[0]?.text || ''; },
    init() {
        this.$nextTick(() => { this.dari = document.querySelector('#hp-dari').value; this.kanal = document.querySelector('#hp-wa')?.value || ''; });
        setInterval(() => this.intip(), 2000);
        setInterval(() => { if (this.mulai) this.jam = jam((Date.now() - this.mulai) / 1000); }, 1000);
    },
    catat(text, me = false) { this.log.push({ text, me }); this.$nextTick(() => (this.$refs.log.scrollTop = 1e6)); if (!me && this.suara && window.speechSynthesis) { const u = new SpeechSynthesisUtterance(text); u.lang = 'id-ID'; speechSynthesis.speak(u); } },
    async langkah(url, data = {}) {
        const f = new FormData();
        Object.entries(data).forEach(([k, v]) => f.append(k, v));
        const r = await fetch(url, { method: 'POST', body: f, headers: { 'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content } });
        if (!r.ok) { kabar('Langkah telepon gagal dijalankan.', true); return; }
        this.uuid = r.headers.get('X-Telepon') || this.uuid;
        await this.jalankan(new DOMParser().parseFromString(await r.text(), 'text/xml').documentElement);
    },
    async jalankan(xml) {
        this.gather = this.rekam = null;
        for (const x of xml.children) {
            if (!this.uuid) return;
            const a = (n) => x.getAttribute(n);
            if (x.tagName === 'Say') this.catat(x.textContent);
            else if (x.tagName === 'Gather') { this.catat(x.textContent); this.gather = { action: a('action'), speech: (a('input') || '').includes('speech') }; this.status = this.gather.speech ? 'Bicara dengan AI' : 'Tekan tombol'; return; }
            else if (x.tagName === 'Dial') { this.status = 'Menunggu petugas'; this.ruang = x.querySelector('Conference')?.getAttribute('waitUrl'); return; }
            else if (x.tagName === 'Record') { this.rekam = a('action'); this.status = 'Rekam pesan'; return; }
            else if (x.tagName === 'Redirect') return this.langkah(x.textContent);
            else if (x.tagName === 'Hangup' || x.tagName === 'Reject') { this.catat('Telepon ditutup oleh sistem.'); return this.tutup(); }
        }
    },
    telepon() { this.log = []; this.mulai = Date.now(); this.lawan = 'Bisnis Anda'; this.uuid = 'baru'; return this.langkah('/app/telepon/latihan/langkah/masuk', { From: '+' + this.dari, To: this.ke }); },
    async whatsapp() {
        this.log = []; this.lawan = 'Bisnis Anda'; this.status = 'Memanggil lewat WhatsApp';
        let offer = 'latihan';
        try { this.wrtc = new Suara(); offer = await this.wrtc.buka(); } catch { this.wrtc = null; kabar('Mikrofon tidak tersedia, latihan berjalan tanpa suara.', true); }
        try { this.uuid = (await api('/app/telepon/latihan/whatsapp', 'POST', { from: this.dari, channel_id: this.kanal, offer })).call; this.mulai = Date.now(); this.catat('Memanggil lewat WhatsApp.'); } catch (e) { kabar(e.message, true); this.bersih(); }
    },
    tekan(k) { const g = this.gather; if (!g) return; this.catat('Menekan ' + k, true); this.langkah(g.action, { Digits: k }); },
    bicara() { const g = this.gather, t = this.ucap.trim(); if (!g || !t) return; this.ucap = ''; this.catat(t, true); this.langkah(g.action, { SpeechResult: t }); },
    tinggalkan() { const a = this.rekam; this.catat('Halo, tolong telepon saya kembali ya.', true); this.langkah(a, { RecordingUrl: 'latihan:pesan', RecordingDuration: 6 }); },
    async intip() {
        if (this.uuid === 'baru') return;
        let c;
        try { c = (await api('/app/telepon/latihan/keadaan?call=' + (this.uuid || ''))).call; } catch { return; }
        if (!c) return;
        if (!this.uuid) { if (c.direction !== 'out') return; this.uuid = c.uuid; this.berdering = true; this.log = []; this.lawan = 'Bisnis Anda menelepon'; this.status = 'Berdering'; this.data = c; this.catat('HP pelanggan berdering.'); return; }
        this.data = c;
        if (!c.live) { if (this.status !== 'Selesai') { this.catat('Telepon selesai.'); this.bersih(); } return; }
        if (c.answer && this.wrtc) await this.wrtc.jawaban(c.answer);
        if (c.step) return this.langkah(c.step);
        if (c.status === 'active' && c.agent && this.status !== 'Berbicara') { this.status = 'Berbicara'; this.mulai = Date.now(); this.catat('Tersambung dengan ' + c.agent + '.'); }
        if (c.status === 'active' && c.hold !== this.ditahan) { this.ditahan = c.hold; c.hold ? this.catat('Anda ditahan. Musik diputar.') : this.status === 'Berbicara' && this.catat('Telepon dilanjutkan.'); }
        if (c.status === 'active' && c.agent && this.agen && this.agen !== c.agent) this.catat('Sekarang bersama ' + c.agent + '.');
        this.agen = c.agent;
        if (c.status === 'queued') this.status = 'Menunggu petugas';
    },
    async angkat() {
        this.berdering = false;
        let answer = null;
        if (this.data.offer && this.data.offer !== 'latihan') try { this.wrtc = new Suara(); answer = await this.wrtc.buka(this.data.offer); } catch { this.wrtc = null; }
        try { await api('/app/telepon/latihan/pelanggan/' + this.uuid, 'POST', { do: 'answer', answer }); this.mulai = Date.now(); } catch (e) { kabar(e.message, true); }
    },
    async tutup() { if (this.uuid && this.uuid !== 'baru') try { await api('/app/telepon/latihan/pelanggan/' + this.uuid, 'POST', { do: 'hangup' }); } catch { /* sudah tertutup */ } this.bersih(); },
    bersih() { this.wrtc?.tutup(); this.wrtc = null; Object.assign(this, { uuid: null, status: 'Selesai', lawan: '', mulai: 0, jam: '', gather: null, rekam: null, berdering: false, agen: null, ditahan: false }); },
});
