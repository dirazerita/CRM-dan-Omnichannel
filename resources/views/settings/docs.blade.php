<x-layout title="Dokumentasi API">
    <x-page title="Dokumentasi API" :back="route('integrations.index')" />
    @php($base = url('/api/v1'))
    <div class="max-w-4xl space-y-5">
        <section class="card space-y-3 p-5"><h2 class="font-bold">Cara memanggil</h2><p>Semua alamat diawali <code class="rounded bg-soft px-1">{{ $base }}</code> dan memakai header Authorization. Batasnya 300 panggilan per menit. Daftar memakai <code class="rounded bg-soft px-1">?page=2</code> dan <code class="rounded bg-soft px-1">?per_page=50</code>.</p><pre class="overflow-x-auto rounded-lg bg-soft p-3 text-[13px]">curl {{ $base }}/contacts \
  -H "Authorization: Bearer crm_TOKEN_ANDA" \
  -H "Accept: application/json"</pre></section>
        <section class="card overflow-x-auto"><table class="tbl"><thead><tr><th>Alamat</th><th>Guna</th><th>Isi yang dikirim</th></tr></thead><tbody>
            @foreach ([['GET', '/me', 'Pemilik token dan ruang kerja', ''], ['GET', '/contacts', 'Cari kontak', '?q='], ['POST', '/contacts', 'Tambah kontak, atau perbarui bila nomor atau emailnya sudah ada', 'name, phone, email, city, tags[], custom{}'], ['PATCH', '/contacts/{id}', 'Ubah kontak', 'sama seperti di atas'], ['GET', '/channels', 'Daftar kanal', ''], ['GET', '/conversations', 'Daftar percakapan', '?status=open'], ['GET', '/conversations/{id}/messages', 'Isi percakapan', ''], ['POST', '/conversations/{id}/messages', 'Balas pelanggan', 'body'], ['POST', '/conversations/{id}/resolve', 'Selesaikan percakapan', 'category'], ['POST', '/messages', 'Kirim pesan ke nomor atau email', 'channel_id, to, name, body atau template + vars[]'], ['GET', '/deals', 'Daftar deal', '?status=open'], ['POST', '/deals', 'Buat deal', 'title, value, contact_id'], ['PATCH', '/deals/{id}', 'Ubah atau pindahkan deal', 'stage_id, value, status'], ['GET', '/tickets', 'Daftar tiket', '?status=open'], ['POST', '/tickets', 'Buat tiket', 'subject, description, priority, contact_id'], ['GET', '/products', 'Daftar produk dan stok', '?q='], ['POST', '/products', 'Tambah atau perbarui produk menurut SKU', 'sku, name, price, stock'], ['GET', '/orders', 'Daftar pesanan', '?status=new'], ['POST', '/orders', 'Buat pesanan', 'contact_id, items[].sku, items[].qty']] as [$m, $p, $g, $b])<tr><td class="whitespace-nowrap font-mono text-[13px]"><b>{{ $m }}</b> {{ $p }}</td><td>{{ $g }}</td><td class="text-[13px] text-muted">{{ $b }}</td></tr>@endforeach</tbody></table></section>
        <section class="card space-y-3 p-5"><h2 class="font-bold">Memeriksa webhook keluar</h2><p>Webhook berformat JSON membawa header <code class="rounded bg-soft px-1">X-Event</code> dan <code class="rounded bg-soft px-1">X-Signature</code>. Cocokkan tanda tangannya dengan kunci webhook Anda sebelum memakai isinya.</p><pre class="overflow-x-auto rounded-lg bg-soft p-3 text-[13px]">$benar = hash_hmac('sha256', file_get_contents('php://input'), $kunci);
if (! hash_equals($benar, $_SERVER['HTTP_X_SIGNATURE'] ?? '')) {
    http_response_code(401);
    exit;
}</pre></section>
    </div>
</x-layout>
