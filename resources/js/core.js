import { Chart, BarController, BarElement, LineController, LineElement, PointElement, CategoryScale, LinearScale, Tooltip, Filler, DoughnutController, ArcElement, Legend } from 'chart.js';

Chart.register(BarController, BarElement, LineController, LineElement, PointElement, CategoryScale, LinearScale, Tooltip, Filler, DoughnutController, ArcElement, Legend);

const csrf = () => document.querySelector('meta[name=csrf-token]')?.content;

/** Permintaan JSON ke server. Melempar Error berisi pesan yang bisa ditampilkan. */
export async function api(url, method = 'GET', body = null) {
    const form = body instanceof FormData;
    let r;
    try {
        r = await fetch(url, {
            method: form ? 'POST' : method,
            headers: { Accept: 'application/json', 'X-CSRF-TOKEN': csrf(), 'X-Requested-With': 'XMLHttpRequest', ...(form || !body ? {} : { 'Content-Type': 'application/json' }) },
            body: form ? body : body ? JSON.stringify(body) : undefined,
        });
    } catch {
        throw new Error('Tidak ada koneksi. Coba lagi.');
    }
    if (r.status === 419 || r.status === 401) throw new Error('Sesi habis. Muat ulang halaman lalu masuk lagi.');
    const data = await r.json().catch(() => ({}));
    if (!r.ok) throw new Error(Object.values(data.errors || {})[0]?.[0] || data.message || 'Terjadi kesalahan di server.');
    return data;
}

export const kabar = (text, bad = false) => window.dispatchEvent(new CustomEvent('kabar', { detail: { text, bad } }));
export const rupiah = (n) => 'Rp' + Math.round(n || 0).toLocaleString('id-ID');
window.kabar = kabar;
window.rupiah = rupiah;
window.api = api;
window.salin = async (text) => {
    try { await navigator.clipboard.writeText(text); kabar('Disalin'); } catch { prompt('Salin teks ini:', text); }
};
window.bukaModal = (id) => window.dispatchEvent(new CustomEvent('buka', { detail: id }));
window.gambarQr = async (canvas, text) => (await import('qrcode')).default.toCanvas(canvas, text, { width: 220, margin: 1 });

export const rangka = (init) => ({
    side: false, waiting: init.waiting, unread: init.unread, notif: [], status: 'online', paletOpen: false, cari: '', hasil: [], pilih: 0,
    bisaPush: !!init.vapid && 'PushManager' in window && Notification.permission !== 'granted',
    init() {
        if ('serviceWorker' in navigator) navigator.serviceWorker.register('/sw.js').catch(() => {});
        addEventListener('keydown', (e) => {
            if ((e.ctrlKey || e.metaKey) && e.key.toLowerCase() === 'k') { e.preventDefault(); this.palet(); }
        });
        setInterval(() => document.hidden || this.muatNotif(true), 30000);
        addEventListener('jumlah-tunggu', (e) => (this.waiting = e.detail));
    },
    palet() { this.paletOpen = true; this.cari = ''; this.telusuri(); this.$nextTick(() => this.$refs.palet.focus()); },
    async telusuri() { try { this.hasil = await api('/app/cari?q=' + encodeURIComponent(this.cari)); this.pilih = 0; } catch (e) { kabar(e.message, true); } },
    async muatNotif(quiet = false) {
        try {
            const d = await api('/app/notifikasi');
            if (quiet && d.unread > this.unread && d.items[0]) kabar(d.items[0].title);
            this.notif = d.items; this.unread = d.unread; this.waiting = d.waiting;
        } catch (e) { quiet || kabar(e.message, true); }
    },
    async bacaSemua() { await api('/app/notifikasi/baca', 'POST'); this.unread = 0; this.notif.forEach((n) => (n.read = true)); },
    async setStatus(s) { try { await api('/app/status', 'POST', { status: s }); this.status = s; } catch (e) { kabar(e.message, true); } },
    gantiTema() { const d = document.documentElement.classList.toggle('dark'); localStorage.tema = d ? 'gelap' : 'terang'; dispatchEvent(new Event('tema')); },
    async nyalakanPush() {
        try {
            if ((await Notification.requestPermission()) !== 'granted') return kabar('Izin notifikasi ditolak di browser ini.', true);
            const reg = await navigator.serviceWorker.ready;
            const pad = init.vapid.replace(/-/g, '+').replace(/_/g, '/');
            const key = Uint8Array.from(atob(pad + '='.repeat((4 - (pad.length % 4)) % 4)), (c) => c.charCodeAt(0));
            const sub = await reg.pushManager.subscribe({ userVisibleOnly: true, applicationServerKey: key });
            await api('/app/push', 'POST', sub.toJSON());
            this.bisaPush = false;
            kabar('Notifikasi aktif di perangkat ini');
        } catch (e) { kabar(e.message, true); }
    },
});

const css = (v) => getComputedStyle(document.documentElement).getPropertyValue(v).trim();
// Urutan warna tetap supaya seri yang sama selalu berwarna sama.
const SERIES = { light: ['--brand', '#d97706', '#2563ab', '#a8325e', '#6d5bb0', '#5f7a2e', '#7a6a58', '#0e7c8a'], dark: ['#34a889', '#e0913a', '#5b97de', '#d3668f', '#9a89dd', '#93b153', '#a8967f', '#3db1c0'] };

export const grafik = (cfg) => ({
    chart: null,
    init() {
        this.draw();
        this._t = () => this.draw();
        addEventListener('tema', this._t);
    },
    destroy() { removeEventListener('tema', this._t); this.chart?.destroy(); },
    draw() {
        this.chart?.destroy();
        const dark = document.documentElement.classList.contains('dark');
        const col = SERIES[dark ? 'dark' : 'light'].map((c) => (c.startsWith('--') ? css(c) : c));
        const line = cfg.type === 'line', ring = cfg.type === 'doughnut';
        const money = cfg.money;
        const fmt = (v) => (money ? rupiah(v) : Number(v).toLocaleString('id-ID') + (cfg.unit || ''));
        const short = (v) => { const a = Math.abs(v); const t = a >= 1e9 ? [1e9, ' M'] : a >= 1e6 ? [1e6, ' jt'] : a >= 1e3 ? [1e3, ' rb'] : [1, '']; return (v / t[0]).toLocaleString('id-ID', { maximumFractionDigits: 1 }) + t[1]; };
        this.chart = new Chart(this.$el.querySelector('canvas'), {
            type: cfg.type || 'bar',
            data: {
                labels: cfg.labels,
                datasets: cfg.series.map((s, i) => ({
                    label: s.label, data: s.data,
                    backgroundColor: ring ? cfg.labels.map((_, k) => col[k % col.length]) : line ? col[i] + '22' : col[i],
                    borderColor: ring ? css('--panel') : col[i], borderWidth: ring ? 2 : line ? 2 : 0, fill: line && cfg.series.length === 1,
                    pointRadius: 0, pointHoverRadius: 4, tension: 0.3, cubicInterpolationMode: 'monotone', borderRadius: 4, maxBarThickness: 34,
                })),
            },
            options: {
                responsive: true, maintainAspectRatio: false, animation: false, indexAxis: cfg.horizontal ? 'y' : 'x', cutout: '66%',
                interaction: { mode: ring ? 'nearest' : 'index', intersect: ring, axis: cfg.horizontal ? 'y' : 'x' },
                plugins: {
                    legend: { display: ring || cfg.series.length > 1, position: ring ? 'right' : 'top', align: 'start', labels: { color: css('--muted'), boxWidth: 10, boxHeight: 10, useBorderRadius: true, borderRadius: 3, font: { family: 'inherit' } } },
                    tooltip: { callbacks: { label: (c) => ` ${c.dataset.label ?? c.label}: ${fmt(c.raw)}` } },
                },
                scales: ring ? {} : {
                    x: { grid: { display: !!cfg.horizontal, color: css('--line') }, border: { display: false }, beginAtZero: true, ticks: { color: css('--muted'), maxRotation: 0, autoSkipPadding: 14, ...(cfg.horizontal ? { callback: (v) => short(v), precision: 0 } : {}) } },
                    y: { grid: { display: !cfg.horizontal, color: css('--line') }, border: { display: false }, beginAtZero: true, ticks: { color: css('--muted'), maxTicksLimit: 6, precision: 0, ...(cfg.horizontal ? {} : { callback: (v) => short(v) }) } },
                },
            },
        });
    },
});

/** Menu titik tiga: dibuka di dekat tombolnya dan dijaga tetap di dalam layar. */
export const menu = () => ({
    open: false, pos: '',
    toggle() {
        this.open = !this.open;
        if (!this.open) return;
        this.$nextTick(() => {
            const b = this.$refs.btn.getBoundingClientRect(), m = this.$refs.menu, w = m.offsetWidth, h = m.offsetHeight;
            const top = b.bottom + 4 + h > innerHeight ? Math.max(8, b.top - h - 4) : b.bottom + 4;
            this.pos = `top:${top}px;left:${Math.min(Math.max(8, b.right - w), innerWidth - w - 8)}px;right:auto;bottom:auto`;
        });
    },
});
