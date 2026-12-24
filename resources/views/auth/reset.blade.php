<x-guest title="Kata sandi baru">
    <h1 class="mb-4 text-lg font-bold">Buat kata sandi baru</h1>
    <form method="post" action="{{ route('password.update') }}" class="space-y-4">@csrf<input type="hidden" name="token" value="{{ $token }}">
        <x-input label="Email" name="email" type="email" :value="$email" required />
        <x-input label="Kata sandi baru" name="password" type="password" required autocomplete="new-password" hint="Minimal 8 karakter, gabungan huruf dan angka." />
        <x-input label="Ulangi kata sandi" name="password_confirmation" type="password" required autocomplete="new-password" />
        <button class="btn btn-primary w-full">Simpan</button>
    </form>
</x-guest>
