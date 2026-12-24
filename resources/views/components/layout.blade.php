@props(['title' => null, 'full' => false])
@php
    $ws = \App\Support\Tenant::get();
    $user = auth()->user();
    $nav = \App\Support\Nav::items();
    $unread = \App\Models\UserNotification::where('user_id', $user->id)->whereNull('read_at')->count();
    $waiting = \App\Models\Conversation::visibleTo($user)->where('status', 'open')->where('unread_count', '>', 0)->count();
@endphp
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="theme-color" content="{{ $ws->color }}">
    <title>{{ $title ? $title.' - ' : '' }}{{ $ws->name }}</title>
    <link rel="manifest" href="{{ route('manifest') }}">
    <link rel="icon" href="/icon.svg" type="image/svg+xml">
    <link rel="apple-touch-icon" href="/icon-192.png">
    <script>if (localStorage.tema === 'gelap' || (!localStorage.tema && matchMedia('(prefers-color-scheme: dark)').matches)) document.documentElement.classList.add('dark');</script>
    <style>:root { --brand: {{ preg_match('/^#[0-9a-f]{6}$/i', $ws->color) ? $ws->color : '#0b6b53' }}; }</style>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="min-h-dvh" x-data="rangka(@js(['waiting' => $waiting, 'unread' => $unread, 'vapid' => config('services.vapid.public')]))">
<a href="#isi" class="sr-only focus:not-sr-only focus:absolute focus:z-50 focus:m-2 focus:rounded focus:bg-panel focus:p-2">Langsung ke isi</a>
<div class="flex min-h-dvh">
    <div class="fixed inset-0 z-30 bg-black/45 lg:hidden" x-show="side" x-cloak x-on:click="side = false"></div>
    <aside class="no-print fixed inset-y-0 left-0 z-40 flex w-60 -translate-x-full flex-col bg-(--side) text-(--side-ink) transition-transform lg:sticky lg:top-0 lg:h-dvh lg:translate-x-0" :class="side && '!translate-x-0'">
        <div class="relative px-3 pt-3" x-data="{ open: false }" x-on:click.outside="open = false">
            <button type="button" x-on:click="open = !open" class="flex w-full items-center gap-2.5 rounded-lg p-2 text-left hover:bg-white/5" aria-label="Ganti ruang kerja">
                @if ($ws->logoUrl())<img src="{{ $ws->logoUrl() }}" alt="" class="size-8 rounded-lg bg-white object-contain">
                @else<span class="flex size-8 items-center justify-center rounded-lg bg-brand font-bold text-white">{{ mb_strtoupper(mb_substr($ws->name, 0, 1)) }}</span>@endif
                <span class="min-w-0 flex-1"><span class="block truncate font-bold text-white">{{ $ws->name }}</span><span class="block text-xs opacity-75">{{ $user->membership()?->role_name }}</span></span>
                <x-i name="chevrons-up-down" class="size-4 opacity-60" />
            </button>
            <div class="menu left-3 right-3 text-ink" x-show="open" x-cloak>
                @foreach ($user->workspaces()->wherePivot('is_active', true)->get() as $w)
                    <form method="post" action="{{ route('workspace.switch', $w->id) }}">@csrf<button class="menu-item {{ $w->id === $ws->id ? 'on' : '' }}"><span class="truncate">{{ $w->name }}</span>@if ($w->is_demo)<x-demo class="ml-auto" />@endif</button></form>
                @endforeach
                <button type="button" class="menu-item border-t" x-on:click="open = false; $dispatch('buka', 'ruang-baru')"><x-i name="plus" /> Ruang kerja baru</button>
            </div>
        </div>
        <nav class="scroll-thin mt-2 flex-1 space-y-3 overflow-y-auto px-3 pb-4" aria-label="Menu utama">
            @foreach ($nav as $group => $links)
                <div>
                    @if ($group !== '')<p class="px-2.5 pb-1 pt-1.5 text-xs font-semibold opacity-60">{{ $group }}</p>@endif
                    @foreach ($links as $l)
                        <a href="{{ $l['url'] }}" class="side-link" @if($l['active']) aria-current="page" @endif><x-dynamic-component component="i" :name="$l['icon']" class="size-[17px] opacity-85" /><span class="truncate">{{ $l['label'] }}</span>
                            @if ($l['route'] === 'inbox')<span class="ml-auto rounded-md bg-[#e4572e] px-1.5 text-xs font-bold text-white" x-show="waiting > 0" x-text="waiting" x-cloak></span>@endif</a>
                    @endforeach
                </div>
            @endforeach
        </nav>
        <x-brand class="border-t border-white/10 px-5 py-3 text-[11.5px] leading-relaxed opacity-75" />
    </aside>

    <div class="flex min-w-0 flex-1 flex-col">
        <header class="no-print sticky top-0 z-20 flex h-14 items-center gap-2 border-b bg-panel/95 px-3 backdrop-blur sm:px-5">
            <button type="button" class="btn btn-ghost btn-icon lg:hidden" x-on:click="side = true" aria-label="Buka menu"><x-i name="menu" class="size-5" /></button>
            <button type="button" x-on:click="palet()" class="flex h-9 min-w-0 max-w-md flex-1 items-center gap-2 rounded-lg border bg-soft px-3 text-left text-muted hover:border-brand"><x-i name="search" /><span class="truncate">Cari kontak, chat, deal, atau menu</span><kbd class="ml-auto hidden rounded border bg-panel px-1.5 text-[11px] sm:block">Ctrl K</kbd></button>
            <div class="ml-auto flex items-center gap-1">
                @if ($ws->is_demo)<x-demo text="Ruang demo" class="hidden sm:inline-flex" />@endif
                @if (izin('calls.use'))@include('partials.softphone')@endif
                <button type="button" class="btn btn-ghost btn-icon" x-on:click="gantiTema()" aria-label="Ganti tema terang atau gelap"><x-i name="moon" class="size-[18px] dark:hidden" /><x-i name="sun" class="hidden size-[18px] dark:block" /></button>
                <div class="relative" x-data="{ open: false }" x-on:click.outside="open = false">
                    <button type="button" class="btn btn-ghost btn-icon relative" x-on:click="open = !open; if (open) muatNotif()" aria-label="Notifikasi"><x-i name="bell" class="size-[18px]" /><span x-show="unread > 0" x-cloak class="absolute right-1.5 top-1.5 size-2 rounded-full bg-[#e4572e]"></span></button>
                    <div class="menu right-0 mt-1 w-80 max-w-[90vw]" x-show="open" x-cloak>
                        <div class="flex items-center justify-between px-2 py-1"><b>Notifikasi</b><button type="button" class="link text-[13px]" x-on:click="bacaSemua()">Tandai dibaca</button></div>
                        <div class="scroll-thin max-h-96 overflow-y-auto"><template x-for="n in notif" :key="n.id"><a :href="n.url || '#'" class="block rounded-lg px-2 py-2 hover:bg-soft" :class="!n.read && 'bg-brand-soft/60'"><span class="block font-semibold" x-text="n.title"></span><span class="block truncate text-[13px] text-muted" x-text="n.body"></span><span class="block text-xs text-muted" x-text="n.ago"></span></a></template><p class="p-4 text-center text-muted" x-show="!notif.length">Belum ada notifikasi</p></div>
                        <button type="button" class="menu-item border-t" x-show="bisaPush" x-on:click="nyalakanPush()"><x-i name="bell-ring" /> Nyalakan notifikasi di perangkat ini</button>
                    </div>
                </div>
                <div class="relative" x-data="{ open: false }" x-on:click.outside="open = false">
                    <button type="button" class="relative rounded-full" x-on:click="open = !open" aria-label="Akun"><x-avatar :name="$user->name" :src="$user->avatarUrl()" size="size-8" /><span class="absolute -bottom-0.5 -right-0.5 size-3 rounded-full border-2 border-panel" :class="{ online: 'bg-green-500', away: 'bg-amber-500', offline: 'bg-gray-400' }[status]"></span></button>
                    <div class="menu right-0 mt-1" x-show="open" x-cloak>
                        <p class="px-2.5 py-1.5"><b class="block">{{ $user->name }}</b><span class="text-[13px] text-muted">{{ $user->email }}</span></p>
                        <div class="border-y py-1" x-init="status = @js($user->membership()?->availability ?? 'online')">
                            @foreach (['online' => 'Siap menerima chat', 'away' => 'Istirahat', 'offline' => 'Tidak bertugas'] as $k => $v)
                                <button type="button" class="menu-item" x-on:click="setStatus('{{ $k }}')"><span class="size-2.5 rounded-full {{ ['online' => 'bg-green-500', 'away' => 'bg-amber-500', 'offline' => 'bg-gray-400'][$k] }}"></span> {{ $v }}<x-i name="check" class="ml-auto" x-show="status === '{{ $k }}'" /></button>
                            @endforeach
                        </div>
                        <a href="{{ route('profile') }}" class="menu-item"><x-i name="user" /> Profil dan keamanan</a>
                        <form method="post" action="{{ route('logout') }}">@csrf<button class="menu-item"><x-i name="log-out" /> Keluar</button></form>
                    </div>
                </div>
            </div>
        </header>
        <main id="isi" class="min-w-0 flex-1 {{ $full ? '' : 'p-4 pb-24 sm:p-6 lg:pb-8' }}">{{ $slot }}</main>
        <nav class="no-print fixed inset-x-0 bottom-0 z-20 grid grid-cols-5 border-t bg-panel pb-[env(safe-area-inset-bottom)] lg:hidden {{ $full ? 'hidden' : '' }}" aria-label="Menu bawah">
            @foreach (\App\Support\Nav::mobile() as $l)
                <a href="{{ $l['url'] }}" class="flex flex-col items-center gap-0.5 py-2 text-[11px] font-medium {{ $l['active'] ? 'text-brand-text' : 'text-muted' }}"><x-dynamic-component component="i" :name="$l['icon']" class="size-5" />{{ $l['short'] ?? $l['label'] }}</a>
            @endforeach
        </nav>
    </div>
</div>

<datalist id="hasil-telepon">@foreach (['Tertarik', 'Minta dihubungi lagi', 'Tidak tertarik', 'Tidak diangkat', 'Nomor salah', 'Selesai'] as $x)<option value="{{ $x }}">@endforeach</datalist>
<x-modal id="ruang-baru" title="Ruang kerja baru">
    <form method="post" action="{{ route('workspace.store') }}" class="space-y-4">@csrf
        <x-input label="Nama bisnis" name="name" required hint="Setiap ruang kerja punya kanal, kontak, dan tim sendiri." />
        <button class="btn btn-primary w-full">Buat ruang kerja</button>
    </form>
</x-modal>

<div x-show="paletOpen" x-cloak class="fixed inset-0 z-50 flex items-start justify-center p-4 pt-[12vh]" x-on:keydown.escape.window="paletOpen = false">
    <div class="absolute inset-0 bg-black/45" x-on:click="paletOpen = false"></div>
    <div class="relative w-full max-w-xl overflow-hidden rounded-2xl bg-panel shadow-2xl">
        <div class="flex items-center gap-2 border-b px-4"><x-i name="search" class="text-muted" /><input x-ref="palet" x-model="cari" x-on:input.debounce.200ms="telusuri()" x-on:keydown.arrow-down.prevent="pilih = Math.min(pilih + 1, hasil.length - 1)" x-on:keydown.arrow-up.prevent="pilih = Math.max(pilih - 1, 0)" x-on:keydown.enter.prevent="hasil[pilih] && (location.href = hasil[pilih].url)" class="h-12 flex-1 bg-transparent outline-none" placeholder="Ketik nama, nomor HP, deal, atau menu" aria-label="Cari"></div>
        <div class="scroll-thin max-h-[50vh] overflow-y-auto p-2"><template x-for="(h, i) in hasil" :key="h.url + i"><a :href="h.url" class="menu-item" :class="i === pilih && 'on'" x-on:mouseenter="pilih = i"><span class="badge" x-text="h.type"></span><span class="truncate font-medium" x-text="h.title"></span><span class="ml-auto truncate text-[13px] text-muted" x-text="h.note"></span></a></template><p class="p-6 text-center text-muted" x-show="!hasil.length">Tidak ada hasil</p></div>
    </div>
</div>

<div class="fixed right-4 top-16 z-[60] flex w-80 max-w-[90vw] flex-col gap-2" aria-live="polite" x-data="{ list: [] }" x-on:kabar.window="const id = Date.now() + Math.random(); list.push({ id, ...$event.detail }); setTimeout(() => list = list.filter(x => x.id !== id), $event.detail.bad ? 8000 : 4500)"
     x-init="@js(array_values(array_filter([session('ok') ? ['text' => session('ok')] : null, session('gagal') || $errors->any() ? ['text' => session('gagal') ?? $errors->first(), 'bad' => true] : null]))).forEach(k => $nextTick(() => $dispatch('kabar', k)))">
    <template x-for="t in list" :key="t.id"><div x-transition class="flex items-start gap-2.5 rounded-xl border bg-panel p-3 shadow-xl" role="status"><span class="mt-1.5 size-2 shrink-0 rounded-full" :class="t.bad ? 'bg-bad' : 'bg-good'"></span><p class="flex-1" x-text="t.text"></p><button type="button" x-on:click="list = list.filter(x => x.id !== t.id)" aria-label="Tutup"><x-i name="x" class="text-muted" /></button></div></template>
</div>
</body>
</html>
