<x-guest title="Sedang diperbarui">
    <h1 class="text-lg font-bold">Sedang diperbarui</h1>
    <p class="mt-1 text-muted">{{ $exception->getMessage() && in_array(503, [403, 404]) && ! str_contains($exception->getMessage(), 'No query results') && ! str_contains($exception->getMessage(), 'route') ? $exception->getMessage() : "Aplikasi sedang diperbarui. Coba lagi beberapa menit." }}</p>
    <a href="/" class="btn btn-primary mt-4">Ke halaman utama</a>
</x-guest>
