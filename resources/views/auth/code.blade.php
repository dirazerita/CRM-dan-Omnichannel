<x-guest title="Kode verifikasi">
    <h1 class="mb-1 text-lg font-bold">Masukkan kode verifikasi</h1><p class="mb-4 text-muted">Buka aplikasi authenticator di ponsel Anda.</p>
    <form method="post" action="{{ route('2fa') }}" class="space-y-4">@csrf
        <x-input label="Kode 6 angka" name="code" inputmode="numeric" autocomplete="one-time-code" maxlength="7" required autofocus class="input text-center text-xl tracking-[0.3em]" />
        <button class="btn btn-primary w-full">Lanjut</button>
    </form>
</x-guest>
