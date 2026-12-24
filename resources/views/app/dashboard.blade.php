<x-layout title="Ringkasan">
    @php($jam = (int) now(tz())->format('G'))
    <x-page :title="($jam < 11 ? 'Selamat pagi' : ($jam < 15 ? 'Selamat siang' : ($jam < 18 ? 'Selamat sore' : 'Selamat malam'))).', '.explode(' ', auth()->user()->name)[0]" :sub="waktu(now(), 'l, j F Y')">
        @if (izin('inbox.view'))<a href="{{ route('inbox') }}" class="btn btn-primary"><x-i name="messages-square" /> Buka inbox</a>@endif
    </x-page>

    @if ($setup)
        <section class="card mb-5 p-5"><h2 class="font-bold">Siapkan ruang kerja Anda</h2>
            <ol class="mt-3 grid gap-x-6 gap-y-1 sm:grid-cols-2">@foreach ($setup as [$t, $ok, $url])<li><a href="{{ $url }}" class="flex items-center gap-2.5 rounded-lg px-2 py-2 hover:bg-soft"><span class="flex size-5 shrink-0 items-center justify-center rounded-full border {{ $ok ? 'border-transparent bg-good text-panel' : '' }}">@if ($ok)<x-i name="check" class="size-3" />@endif</span><span class="{{ $ok ? 'text-muted line-through' : 'font-medium' }}">{{ $t }}</span></a></li>@endforeach</ol>
        </section>
    @endif

    <div class="grid gap-5 lg:grid-cols-3">
        <section class="card lg:col-span-1"><h2 class="border-b px-5 py-3.5 font-bold">Perlu Anda tangani</h2>
            @forelse ($todo as $t)
                <a href="{{ $t['url'] }}" class="flex items-center gap-3 border-b px-5 py-3 last:border-0 hover:bg-soft"><x-dynamic-component component="i" :name="$t['icon']" class="size-[18px] {{ $t['tone'] ? 'text-'.$t['tone'] : 'text-muted' }}" /><span><b class="tabular-nums">{{ $t['n'] }}</b> {{ $t['text'] }}</span><x-i name="chevron-right" class="ml-auto text-muted" /></a>
            @empty
                <x-empty icon="party-popper" title="Semua sudah beres" text="Tidak ada chat, tiket, atau pesanan yang menunggu Anda." />
            @endforelse
        </section>
        <section class="card lg:col-span-2"><div class="flex items-center justify-between border-b px-5 py-3.5"><h2 class="font-bold">{{ $chats !== null ? 'Pelanggan yang paling lama menunggu' : 'Tugas hari ini' }}</h2></div>
            @if ($chats !== null)
                @forelse ($chats as $c)
                    <a href="{{ route('inbox', ['c' => $c->id]) }}" class="flex items-center gap-3 border-b px-5 py-2.5 last:border-0 hover:bg-soft"><x-avatar :name="$c->contact->name" /><span class="min-w-0 flex-1"><span class="flex items-center gap-1.5"><b class="truncate">{{ $c->contact->name }}</b><x-channel :type="$c->channel->type" size="size-4" /></span><span class="block truncate text-[13px] text-muted">{{ $c->last_preview }}</span></span><span class="shrink-0 text-right text-[13px]"><span class="block {{ $c->sla_breached ? 'font-semibold text-bad' : '' }}">{{ durasi($c->waiting_since->diffInSeconds(now())) }}</span><span class="block text-muted">{{ $c->assignee?->name ?? 'Belum ada petugas' }}</span></span></a>
                @empty
                    <x-empty icon="message-circle-heart" title="Tidak ada pelanggan yang menunggu" />
                @endforelse
            @endif
        </section>
    </div>

    @php($nstat = (isset($stats['inbox']) ? 3 : 0) + (isset($stats['commerce']) ? 1 : (isset($stats['deals']) ? 2 : 0)))
    @if ($nstat && (isset($stats['inbox']) || $stats['deals']['n'] || $stats['deals']['won']))
        <h2 class="mb-2 mt-6 font-bold">30 hari terakhir</h2>
        <x-stats :cols="$nstat >= 4 ? 'grid-cols-2 lg:grid-cols-4' : 'grid-cols-2'">
            @isset($stats['inbox'])
                <x-stat label="Percakapan baru" :value="angka($stats['inbox']['total'])" :note="angka($stats['inbox']['open']).' masih terbuka'" :href="route('reports.index')" />
                <x-stat label="Respons pertama (tengah)" :value="durasi($stats['inbox']['first_median'])" :note="$stats['inbox']['breached'].' lewat batas waktu'" />
                <x-stat label="Kepuasan pelanggan" :value="$stats['csat'] ? angka($stats['csat'], 1).' dari 5' : '-'" />
            @endisset
            @isset($stats['commerce'])<x-stat label="Penjualan toko" :value="'Rp'.ringkas($stats['commerce']['revenue'])" :note="$stats['commerce']['orders'].' pesanan lunas'" />@endisset
            @isset($stats['deals'])
                @unless (isset($stats['commerce']))<x-stat label="Deal terbuka" :value="'Rp'.ringkas($stats['deals']['open'])" :note="$stats['deals']['n'].' deal'" :href="route('deals.index')" /><x-stat label="Deal menang" :value="'Rp'.ringkas($stats['deals']['won'])" />@endunless
            @endisset
        </x-stats>
    @endif

    <div class="mt-5 grid gap-5 lg:grid-cols-3">
        @isset($stats['inbox'])
            <section class="card p-5 lg:col-span-2"><h2 class="mb-3 font-bold">Percakapan per hari</h2><x-chart :config="['type' => 'line', 'labels' => $stats['inbox']['daily']['labels'], 'series' => [['label' => 'Masuk', 'data' => $stats['inbox']['daily']['data']], ['label' => 'Selesai', 'data' => $stats['inbox']['daily_resolved']['data']]]]" label="Percakapan masuk dan selesai per hari" /></section>
        @endisset
        <section class="card {{ isset($stats['inbox']) ? '' : 'lg:col-span-3' }}"><div class="flex items-center justify-between border-b px-5 py-3.5"><h2 class="font-bold">Tugas hari ini</h2><a href="{{ route('tasks.index') }}" class="link text-[13px]">Semua tugas</a></div>
            @if ($target)<div class="border-b px-5 py-3"><div class="flex justify-between text-[13px]"><span>Target bulan ini</span><b>{{ (int) min(999, 100 * $won / max(1, $target->value)) }}%</b></div><div class="mt-1.5 h-2 overflow-hidden rounded-full bg-soft"><div class="h-full rounded-full bg-brand" style="width: {{ min(100, 100 * $won / max(1, $target->value)) }}%"></div></div><p class="mt-1 text-[12.5px] text-muted">{{ rupiah($won) }} dari {{ rupiah($target->value) }}</p></div>@endif
            @forelse ($tasks as $t)
                <div class="flex items-start gap-3 border-b px-5 py-2.5 last:border-0"><form method="post" action="{{ route('tasks.done', $t) }}">@csrf<button class="mt-0.5 flex size-5 items-center justify-center rounded-full border hover:border-brand hover:text-brand-text" aria-label="Tandai selesai"><x-i name="check" class="size-3 opacity-0 hover:opacity-100" /></button></form><span class="min-w-0"><span class="block font-medium">{{ $t->title }}</span><span class="block text-[13px] {{ $t->isOverdue() ? 'text-bad' : 'text-muted' }}">{{ waktu($t->due_at, 'j M, H:i') }}{{ $t->contact ? ' · '.$t->contact->name : '' }}</span></span></div>
            @empty
                <x-empty icon="calendar-check" title="Tidak ada tugas untuk hari ini" />
            @endforelse
        </section>
    </div>
</x-layout>
