@props(['type', 'name' => null, 'size' => 'size-5'])
@php($d = \App\Omni\ChannelTypes::get($type))
<span {{ $attributes->merge(['class' => 'inline-flex items-center gap-1.5 whitespace-nowrap']) }}><span class="{{ $size }} inline-flex shrink-0 items-center justify-center rounded-md text-white" style="background: {{ $d['color'] }}" title="{{ $d['label'] }}"><x-dynamic-component component="i" :name="$d['icon']" class="size-[68%]" /></span>@if ($name)<span class="truncate">{{ $name }}</span>@endif</span>
