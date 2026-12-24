@php($color = preg_match('/^#[0-9a-f]{6}$/i', $theme['color'] ?? '') ? $theme['color'] : $ws->color)
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ $p->title ?: $p->name }} - {{ $ws->name }}</title>
    @if ($p->description)<meta name="description" content="{{ $p->description }}"><meta property="og:description" content="{{ $p->description }}">@endif
    <meta property="og:title" content="{{ $p->title ?: $p->name }}">@unless ($p->is_published)<meta name="robots" content="noindex">@endunless
    @php($cover = collect($p->blocks)->pluck('data.image')->filter()->first()) @if ($cover)<meta property="og:image" content="{{ asset('storage/'.$cover) }}">@endif
    <link rel="icon" href="{{ $ws->logoUrl() ?? '/icon.svg' }}"><style>:root { --brand: {{ $color }}; }</style>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="bg-panel">
    @if (! $edit && ! $p->is_published)<p class="badge-warn p-2 text-center text-[13px] font-medium">Draf. Hanya anggota tim Anda yang bisa melihat halaman ini.</p>@endif
    {!! $body !!}
    <x-brand class="border-t py-5 text-center text-xs text-muted" />
</body>
</html>
