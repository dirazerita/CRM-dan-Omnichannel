<x-layout title="Daftar telepon">
    <x-page title="Daftar telepon" sub="Telepon banyak pelanggan satu per satu, atau putar pesan suara otomatis."><button type="button" class="btn btn-primary" x-on:click="$dispatch('buka', 'daftar')"><x-i name="plus" /> Buat daftar</button></x-page>
    @include('calls._tabs')
    <div class="card overflow-x-auto">@if ($rows->isEmpty())<x-empty icon="list-checks" title="Belum ada daftar telepon" text="Pilih segmen atau label, lalu petugas tinggal menekan Telepon berikutnya." />@else<table class="tbl"><thead><tr><th>Nama</th><th>Cara</th><th>Kemajuan</th><th>Status</th><th>Dibuat</th></tr></thead><tbody>@foreach ($rows as $d)<tr><td><a class="font-bold hover:underline" href="{{ route('calls.dialer', $d) }}">{{ $d->name }}</a></td><td>{{ \App\Models\Dialer::TYPES[$d->type] }}</td><td>{{ $d->done_count }} dari {{ $d->targets_count }}</td><td><span class="badge {{ ['running' => 'badge-good', 'done' => 'badge-info'][$d->status] ?? '' }}">{{ ['draft' => 'Draf', 'running' => 'Berjalan', 'paused' => 'Dijeda', 'done' => 'Selesai'][$d->status] }}</span></td><td>{{ waktu($d->created_at, 'j M Y') }}</td></tr>@endforeach</tbody></table>@endif</div>
    {{ $rows->links() }}
    <x-modal id="daftar" title="Buat daftar telepon"><form method="post" action="{{ route('calls.dialers') }}" class="space-y-4" x-data="{ type: 'agent' }">@csrf
        <x-input label="Nama" name="name" required />
        <x-select label="Cara" name="type" :options="\App\Models\Dialer::TYPES" x-model="type" />
        <div class="grid grid-cols-2 gap-4"><x-select label="Segmen" name="segment_id" :options="$segments" empty="Semua kontak" /><x-select label="Label" name="tag_id" :options="$tags" empty="Semua label" /></div>
        <div><label class="label" x-text="type === 'blast' ? 'Pesan yang dibacakan' : 'Naskah untuk petugas'"></label><textarea class="input" name="script" rows="4" :required="type === 'blast'"></textarea><p class="hint">Boleh memakai <code>@{{nama}}</code> dan <code>@{{bisnis}}</code>.</p></div>
        <div x-show="type === 'blast'" class="space-y-4"><x-select label="Bila menekan 1, sambungkan ke" name="queue_id" :options="$queues" empty="Tidak disambungkan" /><x-input label="Telepon per menit" name="per_minute" type="number" min="1" max="30" value="5" hint="Tidak berjalan pada jam tenang. Kontak yang berhenti berlangganan dilewati." /></div>
        <x-input label="Dicoba paling banyak" name="attempts" type="number" min="1" max="5" value="2" />
        <button class="btn btn-primary w-full">Buat daftar</button></form></x-modal>
</x-layout>
