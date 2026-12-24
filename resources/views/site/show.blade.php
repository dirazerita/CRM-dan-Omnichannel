@php($color = preg_match('/^#[0-9a-f]{6}$/i', $theme['color'] ?? '') ? $theme['color'] : $ws->color)
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ $p->title ?: $p->name }} - {{ $ws->name }}</title>
    @if ($p->description)<meta name="description" content="{{ $p->description }}"><meta property="og:description" content="{{ $p->description }}">@endif
    @isset($canonical)<link rel="canonical" href="{{ $canonical }}"><link rel="alternate" type="application/rss+xml" title="{{ $ws->name }}" href="{{ \App\Support\Site::url($ws, 'blog/rss.xml', true) }}">@endisset
    <meta property="og:title" content="{{ $p->title ?: $p->name }}">@if (! $p->is_published || ! ($p->in_index ?? true))<meta name="robots" content="noindex">@endif
    @if ($p->coverUrl())<meta property="og:image" content="{{ $p->coverUrl() }}">@endif
    <link rel="icon" href="{{ $ws->logoUrl() ?? '/icon.svg' }}"><style>:root { --brand: {{ $color }}; }</style>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="bg-panel">
    @if (! $edit && ! $p->is_published)<p class="badge-warn p-2 text-center text-[13px] font-medium">Draf. Hanya anggota tim Anda yang bisa melihat halaman ini.</p>@endif
    @if ($site ?? false)@include('site._head')@endif
    @if ($p->type === 'post')<article class="pb-8"><header class="mx-auto max-w-3xl px-5 pt-12"><p class="text-muted">{{ $p->published_at ? waktu($p->published_at, 'j F Y') : 'Belum terbit' }}@if ($p->category), <a class="hover:underline" href="{{ \App\Support\Site::url($ws, 'blog') }}?kategori={{ urlencode($p->category) }}">{{ $p->category }}</a>@endif</p><h1 class="mt-2 text-balance text-3xl font-bold leading-tight tracking-tight sm:text-4xl">{{ $p->title ?: $p->name }}</h1>@if ($p->cover)<img src="{{ $p->coverUrl() }}" alt="" class="mt-7 w-full rounded-2xl">@endif</header>{!! $body !!}</article>
        @if (($more ?? collect())->isNotEmpty())<section class="mx-auto max-w-5xl px-5 py-10"><h2 class="mb-5 text-xl font-bold">Baca juga</h2><div class="grid gap-5 sm:grid-cols-2 lg:grid-cols-3">@foreach ($more as $x)@include('site._post')@endforeach</div></section>@endif
    @else{!! $body !!}@endif
    @if ($site ?? false)@include('site._foot')@endif
    <x-brand class="border-t py-5 text-center text-xs text-muted" />
</body>
</html>
