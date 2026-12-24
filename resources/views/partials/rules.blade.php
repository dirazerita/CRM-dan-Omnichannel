{{-- Butuh x-data="rulesEditor(rows, meta, match)" di induknya --}}
<div class="space-y-2">
    <p class="flex flex-wrap items-center gap-2" x-show="rows.length > 1">Cocok bila <select class="input !w-auto" name="match" x-model="match" aria-label="Cara cocok"><option value="all">semua syarat</option><option value="any">salah satu syarat</option></select> terpenuhi</p>
    <template x-for="(r, i) in rows" :key="i"><div class="flex flex-wrap items-center gap-2 rounded-xl border bg-soft p-2.5">
        <select class="input !w-48 max-sm:!w-full" :name="`{{ $name ?? 'rules' }}[${i}][field]`" x-model="r.field" x-on:change="fix(r)" aria-label="Kolom"><template x-for="(f, k) in meta.fields" :key="k"><option :value="k" :selected="k === r.field" x-text="f[0]"></option></template></select>
        <select class="input !w-48" :name="`{{ $name ?? 'rules' }}[${i}][op]`" x-model="r.op" aria-label="Perbandingan"><template x-for="(n, k) in ops(r.field)" :key="k"><option :value="k" :selected="k === r.op" x-text="n"></option></template></select>
        <div class="min-w-32 flex-1" x-show="!['filled', 'empty', 'month', 'today'].includes(r.op)">
            <template x-if="meta.lists[kind(r.field)]"><select class="input" :name="`{{ $name ?? 'rules' }}[${i}][value]`" x-model="r.value" aria-label="Nilai"><option value="">Pilih</option><template x-for="(n, k) in meta.lists[kind(r.field)]" :key="k"><option :value="k" :selected="String(k) === String(r.value)" x-text="n"></option></template></select></template>
            <template x-if="!meta.lists[kind(r.field)]"><input class="input" :type="['number', 'days'].includes(kind(r.field)) ? 'number' : 'text'" :name="`{{ $name ?? 'rules' }}[${i}][value]`" x-model="r.value" :placeholder="kind(r.field) === 'days' ? 'Jumlah hari' : r.op === 'contains' ? 'Pisahkan dengan koma' : ''" aria-label="Nilai"></template>
        </div>
        <button type="button" class="btn btn-ghost btn-icon btn-sm text-bad" x-on:click="rows.splice(i, 1)" aria-label="Hapus syarat"><x-i name="trash-2" /></button>
    </div></template>
    <button type="button" class="btn btn-sm" x-on:click="add()"><x-i name="plus" /> Tambah syarat</button>
</div>
