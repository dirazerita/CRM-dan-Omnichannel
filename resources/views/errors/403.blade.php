<x-guest title="Akses ditolak">
    <h1 class="text-lg font-bold">Akses ditolak</h1>
    <p class="mt-1 text-muted">{{ $exception->getMessage() && in_array(403, [403, 404]) && ! str_contains($exception->getMessage(), 'No query results') && ! str_contains($exception->getMessage(), 'route') ? $exception->getMessage() : "Anda tidak punya izin untuk membuka halaman ini." }}</p>
    <a href="/" class="btn btn-primary mt-4">Ke halaman utama</a>
</x-guest>
