<x-guest title="Terjadi kesalahan">
    <h1 class="text-lg font-bold">Terjadi kesalahan</h1>
    <p class="mt-1 text-muted">{{ $exception->getMessage() && in_array(500, [403, 404]) && ! str_contains($exception->getMessage(), 'No query results') && ! str_contains($exception->getMessage(), 'route') ? $exception->getMessage() : "Coba lagi beberapa saat. Bila berulang, hubungi admin." }}</p>
    <a href="/" class="btn btn-primary mt-4">Ke halaman utama</a>
</x-guest>
