@props(['name' => '?', 'src' => null, 'size' => 'size-8', 'text' => 'text-xs'])
@php($hue = crc32((string) $name) % 360)
@if ($src)
    <img src="{{ $src }}" alt="" {{ $attributes->merge(['class' => $size.' rounded-full object-cover shrink-0']) }}>
@else
    <span {{ $attributes->merge(['class' => $size.' '.$text.' rounded-full shrink-0 inline-flex items-center justify-center font-bold text-white']) }} style="background: hsl({{ $hue }} 38% 40%)" aria-hidden="true">{{ \App\Models\User::initialsOf($name) }}</span>
@endif
