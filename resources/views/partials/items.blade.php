{{-- Butuh x-data="itemsEditor(...)" di induknya --}}
<div class="space-y-2">
    <template x-for="(r, i) in rows" :key="i"><div class="grid grid-cols-[1fr_auto] gap-2 rounded-xl border p-2.5 sm:grid-cols-[1.2fr_1.2fr_4.5rem_8rem_5rem_auto] sm:items-center sm:border-0 sm:p-0">
        <select class="input max-sm:col-span-2" :name="`items[${i}][product_id]`" x-model="r.product_id" x-on:change="pick(r)" aria-label="Produk"><option value="">Bukan produk</option><template x-for="p in products" :key="p.id"><option :value="p.id" :selected="String(p.id) === String(r.product_id)" x-text="p.name"></option></template></select>
        <template x-if="opsi(r).length"><select class="input col-span-full" :name="`items[${i}][variant_id]`" x-model="r.variant_id" x-on:change="pilihVariasi(r)" required aria-label="Variasi"><option value="">Pilih variasi</option><template x-for="v in opsi(r)" :key="v.id"><option :value="v.id" :selected="String(v.id) === String(r.variant_id)" x-text="v.name"></option></template></select></template>
        <input class="input max-sm:col-span-2" :name="`items[${i}][name]`" x-model="r.name" placeholder="Nama barang atau jasa" aria-label="Nama">
        <input class="input" type="number" step="any" min="0" :name="`items[${i}][qty]`" x-model="r.qty" aria-label="Jumlah"><input class="input" type="number" step="any" min="0" :name="`items[${i}][price]`" x-model="r.price" aria-label="Harga">
        <label class="relative"><input class="input !pr-6" type="number" step="any" min="0" max="100" :name="`items[${i}][discount]`" x-model="r.discount" aria-label="Diskon persen"><span class="absolute right-2 top-1/2 -translate-y-1/2 text-muted">%</span></label>
        <button type="button" class="btn btn-ghost btn-icon btn-sm text-bad" x-on:click="rows.splice(i, 1)" aria-label="Hapus baris"><x-i name="trash-2" /></button>
    </div></template>
    <button type="button" class="btn btn-sm" x-on:click="add()"><x-i name="plus" /> Tambah baris</button>
</div>
