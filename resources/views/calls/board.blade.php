<x-layout title="Pantau telepon">
    <x-page title="Pantau telepon" sub="Antrean, petugas, dan telepon yang sedang berjalan. Diperbarui tiap 3 detik."></x-page>
    @include('calls._tabs')
    <div x-data="papanTelepon(@js($b))">
        <div class="mb-5 grid grid-cols-2 gap-px overflow-hidden rounded-2xl border bg-line sm:grid-cols-4 xl:grid-cols-7"><template x-for="(v, k) in b.numbers" :key="k"><div class="bg-panel p-4"><p class="text-[13px] text-muted" x-text="k"></p><p class="mt-0.5 text-2xl font-bold tabular-nums" x-text="v"></p></div></template></div>
        <section class="card mb-5 overflow-x-auto"><h2 class="px-5 pt-4 font-bold">Sedang berjalan</h2>
            <p class="px-5 pb-5 pt-1 text-muted" x-show="!b.live.length">Tidak ada telepon saat ini.</p>
            <table class="tbl" x-show="b.live.length"><thead><tr><th>Pelanggan</th><th>Status</th><th>Antrean</th><th>Petugas</th><th>Sejak</th><th></th></tr></thead><tbody><template x-for="c in b.live" :key="c.uuid"><tr>
                <td class="font-bold"><span x-text="c.name"></span> <span class="badge badge-warn" x-show="c.demo">Latihan</span></td><td x-text="c.status"></td><td x-text="c.queue || '-'"></td><td x-text="c.agent || '-'"></td><td class="tabular-nums" x-text="c.for"></td>
                <td class="whitespace-nowrap text-right"><span x-show="c.active" class="inline-flex gap-1"><button type="button" class="btn btn-sm" x-on:click="pantau(c, 'listen')"><x-i name="ear" /> Dengarkan</button><button type="button" class="btn btn-sm" x-on:click="pantau(c, 'whisper')" title="Hanya petugas yang mendengar Anda"><x-i name="message-circle" /> Bisiki</button><button type="button" class="btn btn-sm" x-on:click="pantau(c, 'talk')"><x-i name="users" /> Ikut bicara</button></span></td></tr></template></tbody></table>
        </section>
        <div class="grid gap-5 lg:grid-cols-2">
            <section class="card overflow-x-auto"><h2 class="px-5 pt-4 font-bold">Antrean</h2><table class="tbl"><thead><tr><th>Nama</th><th>Menunggu</th><th>Petugas siap</th><th>Hari ini</th><th>Terlewat</th></tr></thead><tbody><template x-for="q in b.queues" :key="q.name"><tr><td><b x-text="q.name"></b><span class="block text-[12.5px] text-muted" x-text="q.team"></span></td><td class="tabular-nums" :class="q.waiting && 'font-bold text-bad'" x-text="q.waiting"></td><td class="tabular-nums" x-text="q.free"></td><td class="tabular-nums" x-text="q.today"></td><td class="tabular-nums" x-text="q.missed"></td></tr></template></tbody></table></section>
            <section class="card overflow-x-auto"><h2 class="px-5 pt-4 font-bold">Petugas</h2><table class="tbl"><thead><tr><th>Nama</th><th>Keadaan</th><th>Telepon</th><th>Lama bicara</th></tr></thead><tbody><template x-for="a in b.agents" :key="a.name"><tr><td class="font-bold" x-text="a.name"></td><td><span class="mr-1.5 inline-block size-2 rounded-full" :class="{ good: 'bg-good', info: 'bg-info', muted: 'bg-line' }[a.tone]"></span><span x-text="a.state"></span></td><td class="tabular-nums" x-text="a.calls"></td><td class="tabular-nums" x-text="a.talk"></td></tr></template></tbody></table></section>
        </div>
    </div>
</x-layout>
