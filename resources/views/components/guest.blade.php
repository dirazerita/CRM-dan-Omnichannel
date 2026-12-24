@props(['title' => 'Masuk'])
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ $title }} - {{ config('app.name') }}</title>
    <link rel="icon" href="/icon.svg" type="image/svg+xml">
    <script>if (localStorage.tema === 'gelap' || (!localStorage.tema && matchMedia('(prefers-color-scheme: dark)').matches)) document.documentElement.classList.add('dark');</script>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="flex min-h-dvh flex-col items-center justify-center p-4">
    <div class="w-full max-w-sm">
        <div class="mb-5 flex items-center gap-2.5"><img src="/icon.svg" alt="" class="size-9"><b class="text-lg tracking-tight">{{ config('app.name') }}</b></div>
        <div class="card p-6">{{ $slot }}</div>
        <x-brand class="mt-5 text-center text-xs text-muted" />
    </div>
</body>
</html>
