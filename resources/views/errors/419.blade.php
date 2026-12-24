<x-guest title="Sesi habis">
    <h1 class="text-lg font-bold">Sesi habis</h1>
    <p class="mt-1 text-muted">{{ $exception->getMessage() && in_array(419, [403, 404]) && ! str_contains($exception->getMessage(), 'No query results') && ! str_contains($exception->getMessage(), 'route') ? $exception->getMessage() : "Muat ulang halaman sebelumnya lalu coba lagi." }}</p>
    <a href="/" class="btn btn-primary mt-4">Ke halaman utama</a>
</x-guest>
