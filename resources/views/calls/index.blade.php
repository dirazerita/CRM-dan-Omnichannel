<x-layout title="Telepon">
    <x-page title="Telepon" sub="Terima dan buat telepon dari browser, lihat riwayat, rekaman, dan pesan suara.">
        <button type="button" class="btn" x-on:click="$dispatch('buka', 'catat')"><x-i name="plus" /> Catat manual</button>
        <a class="btn" href="{{ route('phone.sim') }}" target="_blank"><x-i name="smartphone" /> Telepon latihan</a>
        <button type="button" class="btn btn-primary" x-on:click="$dispatch('telepon-buka')"><x-i name="phone" /> Telepon pelanggan</button>
    </x-page>
    @include('calls._tabs')
    @unless ($ready)<p class="mb-5 rounded-xl p-3 badge-warn">Akun Twilio belum diisi, jadi telepon sungguhan belum bisa dipakai. Coba alurnya dulu lewat Telepon latihan.@if (izin('settings.manage')) <a class="link" href="{{ route('settings.show', 'voice') }}">Isi akun Twilio</a>@endif</p>@endunless
    <x-stats class="mb-5" cols="grid-cols-2 lg:grid-cols-4"><x-stat label="Panggilan hari ini" :value="$today->count()" /><x-stat label="Tersambung" :value="$today->where('duration', '>', 0)->count()" /><x-stat label="Masuk tidak terjawab" :value="$today->where('direction', 'in')->where('status', 'no-answer')->count()" /><x-stat label="Lama bicara" :value="durasi($today->sum('duration'))" /></x-stats>
    <div class="mb-3 flex flex-wrap items-center gap-2">
        @foreach (['' => 'Semua', 'masuk' => 'Masuk', 'keluar' => 'Keluar', 'terlewat' => 'Tidak terjawab', 'pesan' => 'Pesan suara'] as $k => $l)<a href="{{ route('calls.index', array_filter(['tab' => $k, 'siapa' => request('siapa')])) }}" class="btn btn-sm {{ $tab === $k ? 'btn-primary' : '' }}">{{ $l }}</a>@endforeach
        @if (izin('calls.monitor'))<form class="ml-auto"><input type="hidden" name="tab" value="{{ $tab }}"><select name="siapa" class="input !min-h-8 !w-auto !py-0" onchange="this.form.submit()" aria-label="Petugas"><option value="">Semua petugas</option>@foreach ($people as $id => $n)<option value="{{ $id }}" @selected(request('siapa') == $id)>{{ $n }}</option>@endforeach</select></form>@endif
    </div>
    <div class="card overflow-x-auto">@if ($rows->isEmpty())<x-empty icon="phone" title="Belum ada panggilan" text="Nyalakan telepon di kanan atas, lalu coba lewat Telepon latihan." />@else
        <table class="tbl"><thead><tr><th>Pelanggan</th><th>Arah</th><th>Status</th><th>Petugas</th><th>Lama</th><th>Hasil</th><th>Waktu</th><th></th></tr></thead><tbody>
        @foreach ($rows as $c)<tr>
            <td><a class="font-bold hover:underline" href="{{ route('calls.show', $c) }}">{{ $c->name() }}</a>@if ($c->is_simulated) <x-demo text="Latihan" />@endif</td>
            <td class="whitespace-nowrap"><x-dynamic-component component="i" :name="$c->direction === 'in' ? 'phone-incoming' : 'phone-outgoing'" class="mr-1 inline size-4 text-muted" />{{ $c->direction === 'in' ? 'Masuk' : 'Keluar' }}{{ $c->kind === 'whatsapp' ? ', WhatsApp' : '' }}</td>
            <td>@include('calls._status')</td><td>{{ $c->user?->name ?? '-' }}</td><td class="tabular-nums">{{ $c->duration ? durasi($c->duration) : '-' }}</td><td>{{ $c->outcome ?? '-' }}</td><td class="whitespace-nowrap">{{ waktu($c->created_at) }}</td>
            <td class="text-right">@if ($c->recording_url || ($c->voicemail_url && ! str_starts_with($c->voicemail_url, 'latihan')))<x-i name="audio-lines" class="inline text-muted" title="Ada rekaman" />@endif</td>
        </tr>@endforeach</tbody></table>@endif</div>
    {{-- @icons(phone-incoming, phone-outgoing) --}}
    {{ $rows->links() }}
    <x-modal id="catat" title="Catat panggilan"><form method="post" action="{{ route('calls.store') }}" class="space-y-4">@csrf
        <x-select label="Pelanggan" name="contact_id" :options="$contacts" empty="Pilih kontak" />
        <div class="grid grid-cols-2 gap-4"><x-select label="Arah" name="direction" value="out" :options="['out' => 'Keluar', 'in' => 'Masuk']" /><x-input label="Lama (menit)" name="minutes" type="number" min="0" step="0.5" /></div>
        <x-input label="Hasil" name="outcome" list="hasil-telepon" /><x-textarea label="Catatan" name="note" /><button class="btn btn-primary w-full">Simpan</button></form></x-modal>
</x-layout>
