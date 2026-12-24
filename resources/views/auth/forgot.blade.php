<x-guest title="Lupa kata sandi">
    <h1 class="mb-4 text-lg font-bold">Atur ulang kata sandi</h1>
    @if (session('ok'))<p class="mb-3 font-medium text-good">{{ session('ok') }}</p>@endif
    <form method="post" action="{{ route('password.email') }}" class="space-y-4">@csrf
        <x-input label="Email" name="email" type="email" required autofocus />
        <button class="btn btn-primary w-full">Kirim tautan</button>
    </form>
    <p class="mt-4 text-center text-[13px]"><a class="link" href="{{ route('login') }}">Kembali ke halaman masuk</a></p>
</x-guest>
