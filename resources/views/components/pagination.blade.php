@if ($paginator->hasPages())
<nav class="mt-4 flex items-center justify-between gap-3 text-[13px] text-muted" aria-label="Halaman">
    <span>{{ $paginator->firstItem() }}-{{ $paginator->lastItem() }} dari {{ angka($paginator->total()) }}</span>
    <span class="flex gap-2">
        <a class="btn btn-sm" href="{{ $paginator->previousPageUrl() }}" @if($paginator->onFirstPage()) aria-disabled="true" @endif>Sebelumnya</a>
        <a class="btn btn-sm" href="{{ $paginator->nextPageUrl() }}" @unless($paginator->hasMorePages()) aria-disabled="true" @endunless>Berikutnya</a>
    </span>
</nav>
@endif
