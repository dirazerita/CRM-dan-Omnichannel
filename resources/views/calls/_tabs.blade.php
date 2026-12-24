@php($tabs = array_filter(['calls.index' => ['Riwayat', true], 'calls.dialers' => ['Daftar telepon', true], 'calls.board' => ['Pantau', izin('calls.monitor')], 'calls.report' => ['Laporan', izin('calls.monitor')], 'calls.setup' => ['Atur', izin('settings.manage')]], fn ($t) => $t[1]))
<nav class="scroll-thin mb-5 flex gap-1 overflow-x-auto border-b" aria-label="Bagian telepon">
    @foreach ($tabs as $k => [$l])<a href="{{ route($k) }}" class="whitespace-nowrap border-b-2 px-3 py-2 font-semibold {{ request()->routeIs($k) || ($k === 'calls.dialers' && request()->routeIs('calls.dialer')) || ($k === 'calls.index' && request()->routeIs('calls.show')) ? 'border-brand text-brand-text' : 'border-transparent text-muted hover:text-ink' }}">{{ $l }}</a>@endforeach
</nav>
