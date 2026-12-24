@props(['tag'])
<span class="badge" style="background: color-mix(in srgb, {{ $tag->color }} 14%, var(--panel)); color: color-mix(in srgb, {{ $tag->color }} 80%, var(--ink))">{{ $tag->name }}</span>
