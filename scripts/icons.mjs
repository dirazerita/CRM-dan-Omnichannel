// Salin ikon Lucide yang dipakai tampilan ke resources/icons. Jalankan: npm run icons
import fs from 'node:fs';
import path from 'node:path';
const used = new Set();
const walk = (d) => fs.readdirSync(d, { withFileTypes: true }).forEach((e) => {
    const p = path.join(d, e.name);
    if (e.isDirectory()) return walk(p);
    if (!/\.(php|js)$/.test(e.name)) return;
    const s = fs.readFileSync(p, 'utf8');
    for (const m of s.matchAll(/x-i name="([a-z0-9-]+)"/g)) used.add(m[1]);
    for (const m of s.matchAll(/icon(?:"|'|)\s*(?:=>|:|=)\s*["']([a-z0-9-]+)["']/g)) used.add(m[1]);
    for (const m of s.matchAll(/ikon\(['"]([a-z0-9-]+)['"]/g)) used.add(m[1]);
    // Nama ikon yang dipilih lewat syarat, misalnya :name="$x ? 'check' : 'circle'"
    for (const m of s.matchAll(/x-i :name="([^"]+)"/g)) for (const q of m[1].matchAll(/[?:]\s*'([a-z][a-z0-9-]+)'/g)) used.add(q[1]);
    for (const m of s.matchAll(/@icons\(([^)]+)\)/g)) m[1].split(',').forEach((x) => used.add(x.trim()));
});
['resources/views', 'resources/js', 'app'].forEach(walk);
const src = 'node_modules/lucide-static/icons';
const out = 'resources/icons';
let n = 0;
const missing = [];
for (const name of [...used].sort()) {
    const own = path.join(out, name + '.svg');
    if (fs.existsSync(path.join(src, name + '.svg'))) {
        const svg = fs.readFileSync(path.join(src, name + '.svg'), 'utf8').replace(/<!--[\s\S]*?-->\s*/g, '');
        fs.writeFileSync(own, svg.match(/<svg[^>]*>([\s\S]*)<\/svg>/)[1].replace(/\s*\n\s*/g, '').trim());
        n++;
    } else if (!fs.existsSync(own)) missing.push(name);
}
console.log(`${n} ikon disalin${missing.length ? '. Tidak ditemukan: ' + missing.join(', ') : ''}`);
