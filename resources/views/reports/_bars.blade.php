{{-- $rows: nama => angka --}}
@php($max = max(1, collect($rows)->max()))
@forelse ($rows as $k => $v)<div class="mb-2.5"><div class="mb-1 flex justify-between gap-3 text-[13.5px]"><span class="truncate">{{ $k }}</span><b class="tabular-nums">{{ ($money ?? false) ? rupiah($v) : angka($v) }}</b></div><div class="h-2 overflow-hidden rounded-full bg-soft"><div class="h-full rounded-full bg-brand" style="width: {{ round(100 * $v / $max, 1) }}%"></div></div></div>@empty<p class="text-muted">Belum ada data di rentang ini.</p>@endforelse
