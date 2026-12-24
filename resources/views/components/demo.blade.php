@props(['text' => 'Demo'])
<span {{ $attributes->merge(['class' => 'badge badge-warn']) }} title="Data simulasi. Tidak ada pesan atau uang yang benar-benar berpindah.">{{ $text }}</span>
