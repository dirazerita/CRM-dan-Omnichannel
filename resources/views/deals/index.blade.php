<x-layout title="Pipeline">
    <x-page title="Pipeline">
        <div class="flex rounded-lg border bg-panel p-0.5"><a href="{{ route('deals.index', request()->except('view', 'page')) }}" class="btn btn-ghost btn-sm {{ $list ? '' : '!bg-soft' }}"><x-i name="square-kanban" /> Papan</a><a href="{{ route('deals.index', ['view' => 'daftar'] + request()->except('page')) }}" class="btn btn-ghost btn-sm {{ $list ? '!bg-soft' : '' }}"><x-i name="list" /> Daftar</a></div>
        @if (izin('settings.manage'))<a href="{{ route('deals.pipelines') }}" class="btn btn-icon" aria-label="Atur pipeline" title="Atur pipeline"><x-i name="settings-2" /></a>@endif
        @if (izin('deals.edit'))<button type="button" class="btn btn-primary" x-on:click="$dispatch('buka', 'deal-baru')"><x-i name="plus" /> Deal baru</button>@endif
    </x-page>
    <form class="mb-4 flex flex-wrap gap-2" x-data x-on:change="$el.requestSubmit()">@if ($list)<input type="hidden" name="view" value="daftar">@endif
        @if ($pipes->count() > 1)<select name="pipeline" class="input !w-auto" aria-label="Pipeline">@foreach ($pipes as $p)<option value="{{ $p->id }}" @selected($p->id === $pipe?->id)>{{ $p->name }}</option>@endforeach</select>@endif
        <input class="input !w-64 max-sm:!w-full" name="q" value="{{ request('q') }}" placeholder="Cari deal atau kontak" aria-label="Cari deal">
        @if (izin('deals.all'))<select name="owner" class="input !w-auto" aria-label="Pemilik"><option value="">Semua pemilik</option>@foreach ($people as $id => $n)<option value="{{ $id }}" @selected(request('owner') == $id)>{{ $n }}</option>@endforeach</select>@endif
        @if ($list)<select name="status" class="input !w-auto" aria-label="Status"><option value="">Semua status</option>@foreach (['open' => 'Terbuka', 'won' => 'Menang', 'lost' => 'Kalah'] as $k => $v)<option value="{{ $k }}" @selected(request('status') === $k)>{{ $v }}</option>@endforeach</select>@endif
        @if (request('rotting'))<a href="{{ route('deals.index') }}" class="btn btn-sm self-center">Hanya yang terlalu lama diam <x-i name="x" /></a>@endif
    </form>
    @if ($list)
        <div class="card overflow-x-auto">@if ($deals->isEmpty())<x-empty icon="square-kanban" title="Tidak ada deal yang cocok" />@else<table class="tbl"><thead><tr><th>Deal</th><th>Kontak</th><th>Tahap</th><th class="text-right">Nilai</th><th>Perkiraan closing</th><th>Pemilik</th></tr></thead><tbody>@foreach ($deals as $d)<tr><td><a href="{{ route('deals.show', $d) }}" class="font-bold hover:underline">{{ $d->title }}</a></td><td>{{ $d->contact?->name ?? $d->company?->name }}</td><td><span class="badge {{ ['won' => 'badge-good', 'lost' => 'badge-bad'][$d->status] ?? '' }}">{{ ['won' => 'Menang', 'lost' => 'Kalah'][$d->status] ?? $d->stage?->name }}</span></td><td class="text-right tabular-nums">{{ rupiah($d->value) }}</td><td class="{{ $d->status === 'open' && $d->expected_close_at?->isPast() ? 'text-bad' : '' }}">{{ $d->expected_close_at ? $d->expected_close_at->locale('id')->translatedFormat('j M Y') : '-' }}</td><td>{{ $d->owner?->name }}</td></tr>@endforeach</tbody></table>@endif</div>{{ $deals->links() }}
    @else
        <p class="mb-3 text-muted">{{ $deals->count() }} deal terbuka senilai <b class="text-ink">{{ rupiah($deals->sum('value')) }}</b>, tertimbang {{ rupiah($deals->sum(fn ($d) => $d->weightedValue())) }}. Bulan ini menang {{ rupiah($closed->where('status', 'won')->sum('value')) }} dari {{ $closed->where('status', 'won')->count() }} deal.</p>
        <div class="scroll-thin -mx-4 flex gap-3 overflow-x-auto px-4 pb-4 sm:-mx-6 sm:px-6" x-data="kanban(@js(['edit' => izin('deals.edit'), 'url' => url('app/deal/ID/pindah'), 'field' => 'stage_id']))">
            @foreach ($pipe?->stages ?? [] as $s) @php($in = $deals->where('stage_id', $s->id))
                <section class="flex w-[17.5rem] shrink-0 flex-col rounded-xl bg-soft" aria-label="{{ $s->name }}">
                    <header class="px-3 pb-2 pt-3" data-head="{{ $s->id }}" @if ($s->guidance) title="{{ $s->guidance }}" @endif><div class="flex items-center gap-2"><span class="size-2.5 rounded-full" style="background: {{ $s->color }}"></span><b class="truncate">{{ $s->name }}</b><span class="ml-auto text-[13px] text-muted" data-n>{{ $in->count() }}</span></div><p class="text-[13px] text-muted"><span data-sum>{{ rupiah($in->sum('value')) }}</span>, peluang {{ $s->probability }}%</p></header>
                    <div class="min-h-32 flex-1 space-y-2 px-2 pb-3" data-col="{{ $s->id }}">
                        @foreach ($in as $d)<article class="cursor-grab rounded-lg border bg-panel p-3 shadow-sm" data-id="{{ $d->id }}" data-value="{{ $d->value }}"><a href="{{ route('deals.show', $d) }}" class="block font-semibold leading-snug hover:underline">{{ $d->title }}</a><p class="mt-0.5 truncate text-[13px] text-muted">{{ $d->contact?->name ?? $d->company?->name }}</p><p class="mt-2 font-bold tabular-nums">{{ rupiah($d->value) }}</p>
                            <div class="mt-2 flex items-center gap-1.5 text-[12px] text-muted">@if ($d->expected_close_at)<span class="{{ $d->expected_close_at->isPast() ? 'font-semibold text-bad' : '' }}">{{ $d->expected_close_at->locale('id')->translatedFormat('j M') }}</span>@endif @if ($d->isRotting())<span class="badge badge-warn">{{ $d->daysInStage() }} hari diam</span>@endif @if (in_array($d->priority, ['high', 'urgent']))<span class="badge badge-bad">{{ \App\Models\Conversation::PRIORITIES[$d->priority] }}</span>@endif<span class="ml-auto">@if ($d->owner)<x-avatar :name="$d->owner->name" size="size-6" text="text-[10px]" title="{{ $d->owner->name }}" />@endif</span></div></article>@endforeach
                    </div>
                </section>
            @endforeach
        </div>
    @endif
    @if (izin('deals.edit'))<x-modal id="deal-baru" title="Deal baru" wide><form method="post" action="{{ route('deals.store') }}">@csrf @include('deals._form', ['d' => null, 'stages' => $pipe?->stages ?? collect()])<button class="btn btn-primary mt-5 w-full">Simpan deal</button></form></x-modal>@endif
</x-layout>
