@props(['icon' => 'inbox', 'title', 'text' => null])
<div {{ $attributes->merge(['class' => 'flex flex-col items-center px-6 py-14 text-center']) }}>
    <span class="mb-3 inline-flex size-11 items-center justify-center rounded-xl bg-brand-soft text-brand-text"><x-dynamic-component component="i" :name="$icon" class="size-5" /></span>
    <p class="font-bold">{{ $title }}</p>
    @if ($text)<p class="mt-1 max-w-sm text-muted">{{ $text }}</p>@endif
    @if (trim($slot) !== '')<div class="mt-4 flex flex-wrap justify-center gap-2">{{ $slot }}</div>@endif
</div>
