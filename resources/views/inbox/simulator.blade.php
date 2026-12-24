<x-layout title="Simulator pelanggan">
    <x-page title="Simulator pelanggan" sub="Berpura-pura menjadi pelanggan di kanal demo untuk mencoba bot, AI, dan otomasi. Tidak ada pesan yang keluar dari aplikasi." :back="route('inbox')" />
    @if ($channels->isEmpty())
        <div class="card"><x-empty icon="flask-conical" title="Belum ada kanal demo" text="Tambahkan kanal apa saja dalam mode demo, lalu coba di sini."><a href="{{ route('channels.index') }}" class="btn btn-primary">Tambah kanal</a></x-empty></div>
    @else
    <div x-data="simulator(@js(['channel' => $channels->first()->id, 'who' => 'sim-1', 'url' => route('inbox.simulator')]))" class="grid max-w-4xl gap-5 lg:grid-cols-[18rem_1fr]">
        <div class="card h-fit space-y-4 p-5">
            <div><label class="label" for="s-k">Kanal</label><select id="s-k" class="input" x-model.number="channel">@foreach ($channels as $c)<option value="{{ $c->id }}">{{ $c->name }}</option>@endforeach</select></div>
            <div><label class="label" for="s-n">Nama pelanggan</label><input id="s-n" class="input" x-model="name"></div>
            <div><label class="label" for="s-p">Nomor HP</label><input id="s-p" class="input" x-model="phone"></div>
            <label class="flex items-center gap-2"><input type="checkbox" class="check" x-model="ad"> Datang dari iklan</label>
            <button type="button" class="btn w-full" x-on:click="baru()"><x-i name="user-plus" /> Jadi pelanggan lain</button>
        </div>
        <div class="card flex h-[34rem] flex-col overflow-hidden">
            <div class="flex items-center gap-2 border-b px-4 py-3"><b x-text="name"></b><x-demo text="Simulasi" class="ml-auto" /></div>
            <div class="scroll-thin flex-1 space-y-2 overflow-y-auto bg-bg p-4" x-ref="t">
                <template x-for="m in msgs" :key="m.id"><div class="flex" :class="m.dir === 'in' ? 'justify-end' : 'justify-start'"><div class="bubble max-w-[80%]" :class="m.dir === 'in' ? 'bubble-out' : 'bubble-in'"><template x-if="m.image"><img :src="m.image" alt="" class="mb-1 max-h-40 rounded-lg"></template><p class="whitespace-pre-wrap break-words" x-text="m.text"></p><template x-if="m.cards?.length"><div class="scroll-thin mt-2 flex gap-2 overflow-x-auto"><template x-for="(k, n) in m.cards" :key="n"><div class="w-32 shrink-0 rounded-lg border p-1.5 text-[12px]"><img :src="k.image" alt="" class="h-20 w-full rounded object-cover"><p x-text="k.body"></p></div></template></div></template><button type="button" class="btn btn-sm mt-2 w-full" x-show="m.form" x-on:click="bukaForm(m.form)"><x-i name="clipboard-list" /> <span x-text="m.form?.cta"></span></button><div class="mt-2 flex flex-col gap-1" x-show="m.options.length"><template x-for="o in m.options" :key="o.id"><button type="button" class="btn btn-sm" x-on:click="kirim(o)" x-text="o.title"></button></template></div><p class="mt-1 text-right text-[11px] opacity-70" x-text="m.at"></p></div></div></template>
                <p class="py-10 text-center text-muted" x-show="!msgs.length">Tulis pesan pertama sebagai pelanggan.</p>
            </div>
            <form class="flex gap-2 border-t p-3" x-on:submit.prevent="kirim()"><input class="input" x-model="text" placeholder="Tulis sebagai pelanggan" aria-label="Pesan"><button class="btn btn-primary" :disabled="busy || !text.trim()">Kirim</button></form>
        </div>
        <x-modal id="isi-formulir" title="Formulir WhatsApp"><form class="space-y-4" x-on:submit.prevent="kirimForm()" x-show="form"><p class="font-bold" x-text="form?.title"></p><p x-show="hal === 0 && form?.intro" x-text="form?.intro"></p>
            <template x-for="x in (form?.fields || []).filter((x) => (x.page || 1) === halaman[hal])" :key="x.key"><div><label class="label" x-text="x.label" x-show="x.type !== 'checkbox'"></label>
                <template x-if="x.type === 'textarea'"><textarea class="input" rows="3" x-model="jawab[x.key]" :required="x.required"></textarea></template>
                <template x-if="['text', 'email', 'number', 'date', 'phone'].includes(x.type)"><input class="input" :type="x.type === 'phone' ? 'tel' : x.type" x-model="jawab[x.key]" :required="x.required"></template>
                <template x-if="x.type === 'select'"><select class="input" x-model="jawab[x.key]" :required="x.required"><option value="">Pilih</option><template x-for="o in x.choices" :key="o"><option :value="o" x-text="o"></option></template></select></template>
                <template x-if="x.type === 'multi'"><div class="space-y-1"><template x-for="o in x.choices" :key="o"><label class="flex items-center gap-2"><input type="checkbox" class="check" :value="o" x-model="jawab[x.key]"> <span x-text="o"></span></label></template></div></template>
                <template x-if="x.type === 'checkbox'"><label class="flex items-start gap-2"><input type="checkbox" class="check mt-0.5" x-model="jawab[x.key]" :required="x.required"> <span x-text="x.label"></span></label></template></div></template>
            <button class="btn btn-primary w-full" x-text="hal < halaman.length - 1 ? 'Lanjut' : 'Kirim'"></button></form></x-modal>
    </div>
    @endif
</x-layout>
