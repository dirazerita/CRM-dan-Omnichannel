<x-layout :title="'Telepon '.$c->name()">
    <x-page :title="$c->name()" :sub="($c->direction === 'in' ? 'Telepon masuk' : 'Telepon keluar').($c->kind === 'whatsapp' ? ' lewat WhatsApp' : '').', '.waktu($c->created_at)" :back="route('calls.index')">
        @if ($c->is_simulated)<x-demo text="Telepon latihan" />@endif
        @if ($c->contact_id)<a class="btn" href="{{ route('contacts.show', $c->contact_id) }}"><x-i name="contact" /> Buka kontak</a>@endif
        @if ($c->conversation_id)<a class="btn" href="{{ route('inbox', ['c' => $c->conversation_id]) }}"><x-i name="messages-square" /> Buka chat</a>@endif
        @if ($c->phone)<button type="button" class="btn btn-primary" x-on:click="$dispatch('telepon', { contact_id: @js($c->contact_id), phone: @js($c->contact_id ? null : $c->phone), name: @js($c->name()) })"><x-i name="phone" /> Telepon lagi</button>@endif
    </x-page>
    <div class="grid gap-5 lg:grid-cols-[1fr_20rem]">
        <div class="space-y-5">
            <section class="card p-5"><div class="flex flex-wrap gap-x-8 gap-y-3">
                @foreach (['Lama bicara' => $c->duration ? durasi($c->duration) : '-', 'Menunggu' => $c->wait_seconds ? durasi($c->wait_seconds) : '-', 'Antrean' => $c->queue?->name ?? '-', 'Petugas' => $c->user?->name ?? '-', 'Nomor' => \App\Support\Phone::shown($c->phone) ?? '-'] as $l => $v)<div><p class="text-[13px] text-muted">{{ $l }}</p><p class="font-bold">{{ $v }}</p></div>@endforeach
                <div><p class="text-[13px] text-muted">Status</p>@include('calls._status')</div></div>
                @foreach (['rekaman' => [$c->recording_url, 'Rekaman telepon'], 'pesan' => [$c->voicemail_url, 'Pesan suara']] as $k => [$u, $l])@if ($u)<div class="mt-4"><p class="label">{{ $l }}</p>@if (str_starts_with($u, 'latihan'))<p class="text-muted">Pesan suara latihan, tidak ada suaranya.</p>@else<audio controls preload="none" class="w-full" src="{{ route('calls.audio', [$c, $k]) }}"></audio>@endif</div>@endif @endforeach
                @if ($c->summary)<div class="mt-4"><p class="label">Ringkasan</p><p>{{ $c->summary }}</p></div>@endif
            </section>
            @if ($c->transcript)<section class="card p-5"><h2 class="mb-3 font-bold">Percakapan dengan AI</h2><div class="space-y-2.5">@foreach ($c->transcript as $t)<div class="flex {{ $t['who'] === 'ai' ? 'justify-end' : '' }}"><p class="max-w-[85%] rounded-2xl px-3.5 py-2 {{ $t['who'] === 'ai' ? 'bg-brand-soft' : 'bg-soft' }}"><b class="block text-[12px] text-muted">{{ $t['who'] === 'ai' ? 'AI' : 'Penelepon' }}</b>{{ $t['text'] }}</p></div>@endforeach</div></section>@endif
            <section class="card p-5"><h2 class="mb-3 font-bold">Jalannya telepon</h2><ol class="space-y-2">@forelse ($c->path ?? [] as $p)<li class="flex gap-3"><span class="w-16 shrink-0 tabular-nums text-muted">{{ waktu($p['at'], 'H:i:s') }}</span><span>{{ $p['text'] }}</span></li>@empty<li class="text-muted">Panggilan ini dicatat manual.</li>@endforelse</ol></section>
        </div>
        <form method="post" action="{{ route('calls.update', $c) }}" class="card h-fit space-y-4 p-5">@csrf @method('PUT')
            <h2 class="font-bold">Hasil telepon</h2>
            <x-input label="Hasil" name="outcome" :value="$c->outcome" list="hasil-telepon" />
            <x-textarea label="Catatan" name="note" :value="$c->note" rows="5" />
            @if ($c->provider === 'manual')<x-select label="Arah" name="direction" :value="$c->direction" :options="['out' => 'Keluar', 'in' => 'Masuk']" /><x-input label="Lama (menit)" name="minutes" type="number" min="0" step="0.5" :value="round($c->duration / 60, 1)" />@endif
            <x-input label="Telepon lagi pada" name="callback" type="datetime-local" hint="Membuat tugas untuk Anda" />
            <button class="btn btn-primary w-full">Simpan</button>
        </form>
    </div>
</x-layout>
