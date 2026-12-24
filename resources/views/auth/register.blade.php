<x-guest title="Daftar">
    <h1 class="mb-4 text-lg font-bold">Daftarkan bisnis Anda</h1>
    <form method="post" action="{{ route('register') }}" class="space-y-4">@csrf
        <x-input label="Nama bisnis" name="business" required autofocus />
        <x-input label="Nama Anda" name="name" required autocomplete="name" />
        <x-input label="Email" name="email" type="email" required autocomplete="username" />
        <x-input label="Kata sandi" name="password" type="password" required autocomplete="new-password" hint="Minimal 8 karakter, gabungan huruf dan angka." />
        <x-input label="Ulangi kata sandi" name="password_confirmation" type="password" required autocomplete="new-password" />
        <button class="btn btn-primary w-full">Buat ruang kerja</button>
    </form>
    <p class="mt-4 text-center text-[13px] text-muted">Sudah punya akun? <a class="link" href="{{ route('login') }}">Masuk</a></p>
</x-guest>
