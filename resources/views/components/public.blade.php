@props(['title', 'ws', 'narrow' => false, 'description' => null, 'index' => false])
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ $title }} - {{ $ws->name }}</title>
    @if ($description)<meta name="description" content="{{ $description }}">@endif
    @unless ($index)<meta name="robots" content="noindex">@endunless
    <link rel="icon" href="{{ $ws->logoUrl() ?? '/icon.svg' }}">
    <style>:root { --brand: {{ preg_match('/^#[0-9a-f]{6}$/i', $ws->color) ? $ws->color : '#0b6b53' }}; }</style>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="flex min-h-dvh flex-col">
    <header class="no-print border-b bg-panel"><div class="mx-auto flex h-14 {{ $narrow ? 'max-w-2xl' : 'max-w-5xl' }} items-center gap-2.5 px-4">
        @if ($ws->logoUrl())<img src="{{ $ws->logoUrl() }}" alt="" class="size-8 rounded-lg object-contain">@else<span class="flex size-8 items-center justify-center rounded-lg bg-brand font-bold text-white">{{ mb_strtoupper(mb_substr($ws->name, 0, 1)) }}</span>@endif
        <b class="truncate">{{ $ws->name }}</b>@if ($ws->is_demo)<x-demo />@endif
        <div class="ml-auto flex items-center gap-3">{{ $nav ?? '' }}</div></div></header>
    <main class="mx-auto w-full {{ $narrow ? 'max-w-2xl' : 'max-w-5xl' }} flex-1 px-4 py-6">
        @if (session('ok'))<p class="mb-4 rounded-xl border border-good/40 bg-panel p-3 font-medium text-good" role="status">{{ session('ok') }}</p>@endif
        @if (session('gagal') || $errors->any())<p class="mb-4 rounded-xl border border-bad/40 bg-panel p-3 font-medium text-bad" role="alert">{{ session('gagal') ?? $errors->first() }}</p>@endif
        {{ $slot }}
    </main>
    <x-brand class="border-t py-4 text-center text-xs text-muted" />
</body>
</html>
