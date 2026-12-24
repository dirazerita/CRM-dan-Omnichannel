@php($title = $ws->setting('site.blog_title') ?: 'Blog')
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ $cat !== '' ? $cat.' - ' : '' }}{{ $title }} - {{ $ws->name }}</title>
    <link rel="canonical" href="{{ \App\Support\Site::url($ws, 'blog', true) }}"><link rel="alternate" type="application/rss+xml" title="{{ $ws->name }}" href="{{ \App\Support\Site::url($ws, 'blog/rss.xml', true) }}">
    <link rel="icon" href="{{ $ws->logoUrl() ?? '/icon.svg' }}"><style>:root { --brand: {{ preg_match('/^#[0-9a-f]{6}$/i', $ws->color) ? $ws->color : '#0b6b53' }}; }</style>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="flex min-h-dvh flex-col bg-panel">
    @include('site._head')
    <main class="mx-auto w-full max-w-5xl flex-1 px-5 py-12"><h1 class="text-3xl font-bold tracking-tight sm:text-4xl">{{ $title }}</h1>
        @if ($cats->count() > 1)<nav class="mt-5 flex flex-wrap gap-2" aria-label="Kategori"><a class="btn btn-sm {{ $cat === '' ? '!border-brand !text-brand-text' : '' }}" href="{{ \App\Support\Site::url($ws, 'blog') }}">Semua</a>@foreach ($cats as $c)<a class="btn btn-sm {{ $cat === $c ? '!border-brand !text-brand-text' : '' }}" href="{{ \App\Support\Site::url($ws, 'blog') }}?kategori={{ urlencode($c) }}">{{ $c }}</a>@endforeach</nav>@endif
        <div class="mt-8 grid gap-5 sm:grid-cols-2 lg:grid-cols-3">@forelse ($rows as $x)@include('site._post')@empty<p class="text-muted">Belum ada artikel.</p>@endforelse</div><div class="mt-8">{{ $rows->links() }}</div></main>
    @include('site._foot')
    <x-brand class="border-t py-5 text-center text-xs text-muted" />
</body>
</html>
