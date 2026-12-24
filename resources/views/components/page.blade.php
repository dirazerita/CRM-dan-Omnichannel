@props(['title', 'sub' => null, 'back' => null])
<div {{ $attributes->merge(['class' => 'mb-5 flex flex-wrap items-start justify-between gap-3']) }}>
    <div class="min-w-0">
        @if ($back)<a href="{{ $back }}" class="mb-1 inline-flex items-center gap-1 text-[13px] text-muted hover:text-ink"><x-i name="arrow-left" class="size-3.5" /> Kembali</a>@endif
        <h1 class="text-xl font-bold tracking-tight">{{ $title }}</h1>
        @if ($sub)<p class="mt-0.5 max-w-2xl text-muted">{{ $sub }}</p>@endif
    </div>
    <div class="flex flex-wrap items-center gap-2">{{ $slot }}</div>
</div>
