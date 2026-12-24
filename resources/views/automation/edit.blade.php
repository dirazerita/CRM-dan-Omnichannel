<x-layout :title="$a?->name ?? 'Otomasi baru'">
    <x-page :title="$a ? 'Ubah otomasi' : 'Otomasi baru'" :back="route('automation.index')">@if ($a)<x-menu><x-delete :action="route('automation.destroy', $a)" /></x-menu>@endif</x-page>
    <form method="post" action="{{ $a ? route('automation.update', $a) : route('automation.store') }}" class="max-w-4xl space-y-5">@csrf @if ($a) @method('PUT') @endif
        <section class="card grid gap-4 p-5 sm:grid-cols-2"><x-input label="Nama" name="name" :value="$data['name']" required /><x-select label="Saat ini terjadi" name="event" :value="$data['event']" :options="$events" /></section>
        <section class="card p-5" x-data="rulesEditor(@js(old('conditions', $data['conditions'])), @js($meta), @js($data['match']))"><h2 class="font-bold">Syarat</h2><p class="mb-3 text-muted" x-show="!rows.length">Tanpa syarat, otomasi jalan setiap kali kejadian itu terjadi.</p>@include('partials.rules', ['name' => 'conditions'])</section>
        <section class="card p-5" x-data="actionsEditor(@js(old('actions', $data['actions'])), @js($meta))"><h2 class="mb-3 font-bold">Aksi</h2>@include('partials.actions')</section>
        <section class="card grid gap-4 p-5 sm:grid-cols-2"><x-input label="Tunggu dulu (menit)" name="delay_minutes" type="number" min="0" :value="$a->delay_minutes ?? 0" /><div class="space-y-3"><x-check label="Sekali saja per pelanggan" name="once_per_contact" :checked="$a?->once_per_contact" /><x-check label="Aktif" name="is_active" :checked="$a?->is_active ?? true" /></div></section>
        <button class="btn btn-primary">Simpan otomasi</button>
    </form>
    @if ($logs->isNotEmpty())<section class="card mt-6 max-w-4xl p-5"><h2 class="mb-2 font-bold">Riwayat</h2>@foreach ($logs as $l)<p class="flex justify-between gap-3 border-b py-2 last:border-0"><span>{{ $l->contact?->name ?? 'Tanpa kontak' }} <span class="text-muted">{{ $l->detail }}</span></span><span class="whitespace-nowrap text-muted">{{ ['done' => 'Selesai', 'failed' => 'Gagal', 'waiting' => 'Menunggu'][$l->status] ?? $l->status }}, {{ lalu($l->created_at) }}</span></p>@endforeach</section>@endif
</x-layout>
