@php($ws = \App\Support\Tenant::get())
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover"><meta name="csrf-token" content="{{ csrf_token() }}">
    <title>Telepon - {{ $ws->name }}</title>
    <script>if (matchMedia('(prefers-color-scheme: dark)').matches) document.documentElement.classList.add('dark');</script>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="bg-panel">
    {{-- Layar telepon di dalam aplikasi Android dan iOS. Dibuka dengan tautan sekali pakai, tanpa menu web. --}}
    @include('partials.softphone', ['diHp' => ['call' => $call, 'wa' => $wa, 'pick' => $pick]])
    <x-brand class="fixed inset-x-0 bottom-2 z-[56] px-3 text-center text-[11px] text-muted" />
    <div x-data="{ list: [] }" x-on:kabar.window="list.push({ id: Date.now() + Math.random(), ...$event.detail }); setTimeout(() => list.shift(), 5000)" class="fixed inset-x-3 top-3 z-[90] space-y-2" role="status"><template x-for="t in list" :key="t.id"><p class="rounded-xl border bg-panel px-4 py-3 font-semibold shadow-lg" :class="t.bad && 'text-bad'" x-text="t.text"></p></template></div>
</body>
</html>
