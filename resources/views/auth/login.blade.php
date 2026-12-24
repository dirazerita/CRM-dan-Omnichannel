<x-guest title="Masuk">
    <h1 class="mb-4 text-lg font-bold">Masuk ke ruang kerja Anda</h1>
    @if (session('ok'))<p class="mb-3 font-medium text-good">{{ session('ok') }}</p>@endif
    @if (session('gagal'))<p class="mb-3 font-medium text-bad">{{ session('gagal') }}</p>@endif
    @if (request('sso'))<p class="mb-3 font-medium text-bad">{{ request('sso') === 'sesi' ? 'Sesi SSO tidak cocok atau sudah lewat. Coba lagi.' : 'Jawaban dari penyedia SSO ditolak. Minta admin memeriksa sertifikat, entity ID, dan alamat ACS.' }}</p>@endif
    <form method="post" action="{{ route('login') }}" class="space-y-4" x-data>@csrf
        <x-input label="Email" name="email" type="email" required autocomplete="username" autofocus x-ref="email" />
        <x-input label="Kata sandi" name="password" type="password" required autocomplete="current-password" x-ref="password" />
        <div class="flex items-center justify-between"><x-check label="Ingat saya" name="remember" /><a class="link text-[13px]" href="{{ route('password.request') }}">Lupa kata sandi</a></div>
        <button class="btn btn-primary w-full">Masuk</button>
        @if ($demo)
            <div class="border-t pt-3"><p class="mb-2 text-[13px] text-muted">Coba dengan akun contoh, kata sandinya <b class="text-ink">demo12345</b></p>
                <div class="flex flex-wrap gap-1.5">@foreach (['owner' => 'Pemilik', 'supervisor' => 'Supervisor', 'cs' => 'Agen CS', 'sales' => 'Sales'] as $k => $v)<button type="button" class="btn btn-sm" x-on:click="$refs.email.value = '{{ $k }}@demo.test'; $refs.password.value = 'demo12345'; $el.form.requestSubmit()">{{ $v }}</button>@endforeach</div></div>
        @endif
    </form>
    <p class="mt-4 text-center text-[13px]"><a class="link" href="{{ route('sso') }}">Masuk dengan SSO perusahaan</a></p>
    @if ($open)<p class="mt-4 text-center text-[13px] text-muted">Belum punya akun? <a class="link" href="{{ route('register') }}">Daftarkan bisnis</a></p>@endif
</x-guest>
