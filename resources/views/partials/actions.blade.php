{{-- Butuh x-data="actionsEditor(rows, meta)" di induknya --}}
<div class="space-y-2">
    <template x-for="(r, i) in rows" :key="i"><div class="flex flex-wrap items-start gap-2 rounded-xl border bg-soft p-2.5">
        <select class="input !w-56 max-sm:!w-full" :name="`{{ $name ?? 'actions' }}[${i}][type]`" x-model="r.type" x-on:change="r.value = ''" aria-label="Aksi"><template x-for="(a, k) in meta.actions" :key="k"><option :value="k" :selected="k === r.type" x-text="a[0]"></option></template></select>
        <div class="min-w-40 flex-1">
            <template x-if="meta.lists[kind(r.type)] && kind(r.type) !== 'tag'"><select class="input" :name="`{{ $name ?? 'actions' }}[${i}][value]`" x-model="r.value" required aria-label="Isi"><option value="">Pilih</option><template x-for="(n, k) in meta.lists[kind(r.type)]" :key="k"><option :value="k" :selected="String(k) === String(r.value)" x-text="n"></option></template></select></template>
            <template x-if="kind(r.type) === 'text'"><textarea class="input !min-h-[2.4rem]" rows="2" :name="`{{ $name ?? 'actions' }}[${i}][value]`" x-model="r.value" placeholder="Boleh memakai @{{nama_depan}}" aria-label="Isi"></textarea></template>
            <template x-if="['tag', 'number', 'url', 'field'].includes(kind(r.type))"><input class="input" :type="kind(r.type) === 'number' ? 'number' : 'text'" :list="kind(r.type) === 'tag' ? 'daftar-label' : null" :name="`{{ $name ?? 'actions' }}[${i}][value]`" x-model="r.value" :placeholder="{ tag: 'Nama label', number: 'Angka', url: 'https://', field: 'kota=Surabaya' }[kind(r.type)]" required aria-label="Isi"></template>
        </div>
        <span class="flex"><button type="button" class="btn btn-ghost btn-icon btn-sm" x-on:click="move(i, -1)" aria-label="Naikkan"><x-i name="chevron-up" /></button><button type="button" class="btn btn-ghost btn-icon btn-sm" x-on:click="move(i, 1)" aria-label="Turunkan"><x-i name="chevron-down" /></button><button type="button" class="btn btn-ghost btn-icon btn-sm text-bad" x-on:click="rows.splice(i, 1)" aria-label="Hapus aksi"><x-i name="trash-2" /></button></span>
    </div></template>
    <button type="button" class="btn btn-sm" x-on:click="add()"><x-i name="plus" /> Tambah aksi</button>
    <datalist id="daftar-label"><template x-for="(n, k) in meta.lists.tag" :key="k"><option :value="k"></option></template></datalist>
</div>
