<x-guest title="Wajib SSO">
    <h1 class="mb-1 text-lg font-bold">{{ $ws->name }} mewajibkan SSO</h1><p class="mb-4 text-muted">Keluar dulu, lalu masuk lagi lewat akun perusahaan.</p>
    <form method="post" action="{{ route('logout') }}">@csrf<button class="btn btn-primary w-full">Keluar</button></form><p class="mt-4 text-center text-[13px]">Setelah itu buka <b class="break-all">{{ route('sso.start', $ws->slug) }}</b></p>
</x-guest>
