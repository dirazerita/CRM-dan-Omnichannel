<x-guest title="Halaman tidak ditemukan">
    <h1 class="text-lg font-bold">Halaman tidak ditemukan</h1>
    <p class="mt-1 text-muted">{{ $exception->getMessage() && in_array(404, [403, 404]) && ! str_contains($exception->getMessage(), 'No query results') && ! str_contains($exception->getMessage(), 'route') ? $exception->getMessage() : "Alamatnya salah atau datanya sudah dihapus." }}</p>
    <a href="/" class="btn btn-primary mt-4">Ke halaman utama</a>
</x-guest>
