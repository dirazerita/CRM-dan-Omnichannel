<x-layout title="Kontak">
    <x-page title="Kontak" :sub="angka($rows->total()).' kontak'">
        <x-menu label="Lainnya"><a class="menu-item" href="{{ route('contacts.segments') }}"><x-i name="filter" /> Segmen</a><a class="menu-item" href="{{ route('contacts.repeat') }}"><x-i name="repeat" /> Saatnya belanja lagi</a>
            @if (izin('contacts.delete'))<a class="menu-item" href="{{ route('contacts.duplicates') }}"><x-i name="copy" /> Cari kontak ganda</a>@endif
            @if (izin('contacts.export'))<a class="menu-item border-t" href="{{ route('contacts.import') }}"><x-i name="upload" /> Impor dari Excel atau CSV</a><a class="menu-item" href="{{ route('contacts.export', request()->query()) }}"><x-i name="download" /> Ekspor hasil saringan</a>@endif</x-menu>
        @if (izin('contacts.edit'))<button type="button" class="btn btn-primary" x-on:click="$dispatch('buka', 'kontak-baru')"><x-i name="plus" /> Kontak baru</button>@endif
    </x-page>
    <div class="scroll-thin mb-4 flex gap-2 overflow-x-auto pb-1">
        <a href="{{ route('contacts.index', request()->except('stage', 'page')) }}" class="btn btn-sm {{ request('stage') ? '' : '!border-brand !text-brand-text' }}">Semua</a>
        @foreach ($stages as $s)<a href="{{ route('contacts.index', ['stage' => $s->id] + request()->except('page')) }}" class="btn btn-sm {{ request('stage') == $s->id ? '!border-brand !text-brand-text' : '' }}"><span class="size-2 rounded-full" style="background: {{ $s->color }}"></span>{{ $s->name }} <span class="text-muted">{{ $s->contacts_count }}</span></a>@endforeach
    </div>
    <form class="mb-4 flex flex-wrap gap-2" x-data x-on:change="$el.requestSubmit()">
        @if (request('stage'))<input type="hidden" name="stage" value="{{ request('stage') }}">@endif
        <input class="input !w-64 max-sm:!w-full" name="q" value="{{ request('q') }}" placeholder="Cari nama, nomor, email" aria-label="Cari kontak">
        @foreach (['segment' => ['Segmen', $segments->pluck('name', 'id')], 'tag' => ['Label', $tags], 'owner' => ['Pemilik', $people], 'source' => ['Sumber', $sources]] as $k => [$l, $o])<select name="{{ $k }}" class="input !w-auto" aria-label="{{ $l }}"><option value="">{{ $l }}</option>@foreach ($o as $id => $n)<option value="{{ $id }}" @selected((string) request($k) === (string) $id)>{{ $n }}</option>@endforeach</select>@endforeach
        <select name="sort" class="input !w-auto" aria-label="Urutan">@foreach (['baru' => 'Terbaru', 'nama' => 'Nama', 'skor' => 'Skor tertinggi', 'belanja' => 'Belanja terbanyak', 'aktif' => 'Chat terakhir'] as $k => $v)<option value="{{ $k }}" @selected(request('sort') === $k)>{{ $v }}</option>@endforeach</select>
    </form>
    <form method="post" action="{{ route('contacts.bulk') }}" x-data="{ ids: [], type: 'tag' }" x-on:submit="if (type === 'delete' && !confirm('Hapus ' + ids.length + ' kontak beserta semua chatnya? Tidak bisa dibatalkan.')) $event.preventDefault()">@csrf
        @if (izin('contacts.edit'))<div class="mb-3 flex flex-wrap items-center gap-2" x-show="ids.length" x-cloak><b x-text="ids.length + ' dipilih'"></b><select name="type" class="input !w-auto" x-model="type" aria-label="Tindakan"><option value="tag">Tambah label</option><option value="untag">Lepas label</option><option value="owner">Ganti pemilik</option><option value="stage">Ubah tahap</option><option value="sequence">Masukkan ke rangkaian</option>@if (izin('contacts.delete'))<option value="delete">Hapus</option>@endif</select>
            <template x-if="type === 'tag' || type === 'untag'"><input class="input !w-44" name="value" list="lbl" placeholder="Nama label" required></template><datalist id="lbl">@foreach ($tags as $t)<option value="{{ $t }}"></option>@endforeach</datalist>
            <template x-if="type === 'owner'"><select class="input !w-auto" name="value"><option value="">Tanpa pemilik</option>@foreach ($people as $id => $n)<option value="{{ $id }}">{{ $n }}</option>@endforeach</select></template>
            <template x-if="type === 'stage'"><select class="input !w-auto" name="value">@foreach ($stages as $s)<option value="{{ $s->id }}">{{ $s->name }}</option>@endforeach</select></template>
            <template x-if="type === 'sequence'"><select class="input !w-auto" name="value">@foreach ($sequences as $id => $n)<option value="{{ $id }}">{{ $n }}</option>@endforeach</select></template>
            <button class="btn btn-primary">Terapkan</button></div>@endif
        <div class="card overflow-x-auto">
            @if ($rows->isEmpty())<x-empty icon="contact" title="Tidak ada kontak yang cocok" text="Kontak baru juga masuk sendiri saat pelanggan menulis di kanal mana pun." />@else
            <table class="tbl"><thead><tr><th class="w-px"><input type="checkbox" class="check" x-on:change="ids = $event.target.checked ? @js($rows->pluck('id')) : []" aria-label="Pilih semua"></th><th>Nama</th><th>Tahap</th><th>Label</th><th>Pemilik</th><th class="text-right">Skor</th><th class="text-right">Belanja</th><th>Chat terakhir</th></tr></thead><tbody>
                @foreach ($rows as $c)<tr>
                    <td><input type="checkbox" class="check" name="ids[]" value="{{ $c->id }}" x-model.number="ids" aria-label="Pilih {{ $c->name }}"></td>
                    <td><a href="{{ route('contacts.show', $c) }}" class="flex items-center gap-2.5"><x-avatar :name="$c->name" /><span class="min-w-0"><span class="flex items-center gap-1.5"><b class="whitespace-nowrap">{{ $c->name }}</b>@foreach ($c->identities->unique('channel_type') as $i)<x-channel :type="$i->channel_type" size="size-4" />@endforeach</span><span class="block whitespace-nowrap text-[13px] text-muted">{{ $c->shownPhone() ?? $c->shownEmail() ?? '-' }}{{ $c->company ? ', '.$c->company->name : '' }}</span></span></a></td>
                    <td class="whitespace-nowrap">@if ($c->stage)<span class="flex items-center gap-1.5"><span class="size-2 rounded-full" style="background: {{ $c->stage->color }}"></span>{{ $c->stage->name }}</span>@else - @endif</td>
                    <td><span class="flex flex-wrap gap-1">@foreach ($c->tags->take(3) as $t)<x-tag :tag="$t" />@endforeach</span></td>
                    <td class="whitespace-nowrap">{{ $c->owner?->name ?? '-' }}</td><td class="text-right tabular-nums">{{ $c->score }}</td><td class="whitespace-nowrap text-right tabular-nums">{{ $c->orders_total > 0 ? rupiah($c->orders_total) : '-' }}</td><td class="whitespace-nowrap text-muted">{{ lalu($c->last_inbound_at) }}</td>
                </tr>@endforeach
            </tbody></table>@endif
        </div>
    </form>
    {{ $rows->links() }}
    <x-modal id="kontak-baru" title="Kontak baru" wide><form method="post" action="{{ route('contacts.store') }}" x-data="kartuNama(@js(route('contacts.card')))">@csrf<label class="btn mb-4 cursor-pointer"><x-i name="scan-line" /> <span x-text="busy ? 'Membaca kartu' : 'Pindai kartu nama'">Pindai kartu nama</span><input type="file" class="sr-only" accept="image/jpeg,image/png,image/webp" capture="environment" x-on:change="baca($event)"></label> @include('contacts._form')<button class="btn btn-primary mt-5 w-full">Simpan kontak</button></form></x-modal>
</x-layout>
