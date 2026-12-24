@props(['label', 'value', 'note' => null, 'tone' => null, 'href' => null])
@php($tag = $href ? 'a' : 'div')
<{{ $tag }} @if($href) href="{{ $href }}" @endif {{ $attributes->merge(['class' => 'block bg-panel p-4 '.($href ? 'hover:bg-soft' : '')]) }}>
    <p class="text-[13px] text-muted">{{ $label }}</p>
    <p class="mt-0.5 text-2xl font-bold tabular-nums tracking-tight {{ $tone ? 'text-'.$tone : '' }}">{{ $value }}</p>
    @if ($note)<p class="mt-0.5 text-[12.5px] text-muted">{{ $note }}</p>@endif
</{{ $tag }}>
