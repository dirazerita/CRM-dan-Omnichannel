<x-guest title="Masuk dengan SSO">
    <h1 class="mb-1 text-lg font-bold">Masuk dengan SSO</h1><p class="mb-4 text-muted">Anda akan masuk lewat akun perusahaan, misalnya Google Workspace atau Microsoft.</p>
    @if (session('gagal'))<p class="mb-3 font-medium text-bad">{{ session('gagal') }}</p>@endif
    <form method="get" class="space-y-4"><x-input label="Alamat bisnis" name="bisnis" required placeholder="misalnya toko-kopi-nusa" hint="Tanyakan ke admin bila tidak tahu. Alamat ini juga ada di tautan toko dan pusat bantuan." /><button class="btn btn-primary w-full">Lanjut</button></form>
    <p class="mt-4 text-center text-[13px]"><a class="link" href="{{ route('login') }}">Masuk dengan kata sandi</a></p>
</x-guest>
