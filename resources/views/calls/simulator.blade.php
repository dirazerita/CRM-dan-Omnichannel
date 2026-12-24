<x-layout title="Telepon latihan">
    <x-page title="Telepon latihan" sub="Halaman ini berperan sebagai HP pelanggan. Tidak ada nomor yang dihubungi." :back="route('calls.index')"><x-demo text="Latihan" /></x-page>
    <div class="grid gap-6 lg:grid-cols-[20rem_1fr]" x-data="hpLatihan()">
        <div class="mx-auto w-full max-w-xs rounded-[2.2rem] border-8 border-[#1b2723] bg-panel p-5 shadow-xl">
            <p class="text-center text-[13px] text-muted" x-text="status"></p>
            <p class="mt-1 min-h-7 text-center text-lg font-bold" x-text="lawan || namaSaya"></p>
            <p class="min-h-6 text-center tabular-nums text-muted" x-text="uuid ? jam : ''"></p>
            <div class="mt-4 grid grid-cols-3 gap-2">@foreach (['1', '2', '3', '4', '5', '6', '7', '8', '9', '*', '0', '#'] as $k)<button type="button" class="rounded-full border py-2.5 text-lg font-semibold hover:bg-soft disabled:opacity-40" :disabled="!gather" x-on:click="tekan('{{ $k }}')">{{ $k }}</button>@endforeach</div>
            <div class="mt-4 space-y-2" x-show="!uuid"><button type="button" class="btn btn-primary w-full" x-on:click="telepon()"><x-i name="phone" /> Telepon bisnis</button>
                <button type="button" class="btn w-full" x-show="kanal" x-on:click="whatsapp()"><x-i name="message-circle" /> Panggilan WhatsApp</button></div>
            <div class="mt-4 space-y-2" x-show="uuid" x-cloak><button type="button" class="btn btn-primary w-full" x-show="berdering" x-on:click="angkat()"><x-i name="phone" /> Angkat</button><button type="button" class="btn btn-danger w-full" x-on:click="tutup()"><x-i name="phone-off" /> Tutup telepon</button></div>
        </div>
        <div class="space-y-5">
            <section class="card grid gap-4 p-5 sm:grid-cols-2">
                <div><label class="label" for="hp-dari">Berperan sebagai</label><select id="hp-dari" class="input" x-model="dari" :disabled="!!uuid">@foreach ($contacts as $p => $n)<option value="{{ $p }}">{{ $n }}</option>@endforeach<option value="081200009999">Nomor baru yang belum dikenal</option></select></div>
                <div><label class="label" for="hp-ke">Menelepon ke</label><select id="hp-ke" class="input" x-model="ke" :disabled="!!uuid"><option value="">Nomor utama</option>@foreach ($numbers as $p => $n)<option value="{{ $p }}">{{ $n ?: $p }}</option>@endforeach</select></div>
                @if ($channels->isNotEmpty())<div><label class="label" for="hp-wa">Kanal WhatsApp latihan</label><select id="hp-wa" class="input" x-model="kanal">@foreach ($channels as $id => $n)<option value="{{ $id }}">{{ $n }}</option>@endforeach</select></div>@endif
                <label class="flex items-center gap-2.5 self-end pb-2 font-medium"><input type="checkbox" class="check" x-model="suara"> Bacakan suara mesin</label>
            </section>
            <section class="card p-5"><h2 class="font-bold">Yang didengar pelanggan</h2>
                <div class="mt-3 max-h-96 space-y-2 overflow-y-auto" x-ref="log"><p class="text-muted" x-show="!log.length">Nyalakan telepon di browser petugas dulu (kanan atas), lalu telepon dari HP latihan ini. Buka halaman petugas di tab lain supaya terlihat berdering.</p><template x-for="(l, i) in log" :key="i"><p class="rounded-xl px-3 py-2" :class="l.me ? 'ml-10 bg-brand-soft' : 'mr-10 bg-soft'" x-text="l.text"></p></template></div>
                <form class="mt-4 flex gap-2" x-show="gather && gather.speech" x-cloak x-on:submit.prevent="bicara()"><input class="input" x-model="ucap" placeholder="Ketik yang diucapkan pelanggan" aria-label="Ucapan"><button class="btn btn-primary">Ucapkan</button></form>
                <button type="button" class="btn mt-4" x-show="rekam" x-cloak x-on:click="tinggalkan()"><x-i name="mic" /> Tinggalkan pesan suara</button>
            </section>
        </div>
    </div>
</x-layout>
