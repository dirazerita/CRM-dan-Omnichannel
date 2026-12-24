{{-- Butuh f = [kunci, label, jenis, pilihan] dan o = objek isinya --}}
<label class="block"><span class="label" x-text="f[1]"></span>
    <template x-if="['text', 'url'].includes(f[2])"><input class="input" type="text" x-model="o[f[0]]" :placeholder="f[2] === 'url' ? 'https:// atau #formulir' : ''"></template>
    <template x-if="f[2] === 'area'"><textarea class="input" rows="4" x-model="o[f[0]]"></textarea></template>
    <template x-if="f[2] === 'datetime'"><input class="input" type="datetime-local" x-model="o[f[0]]"></template>
    <template x-if="f[2] === 'select'"><select class="input" x-model="o[f[0]]"><template x-for="[k, l] in Object.entries(f[3])" :key="k"><option :value="k" x-text="l" :selected="k === o[f[0]]"></option></template></select></template>
    <template x-if="f[2] === 'form'"><select class="input" x-model="o[f[0]]"><option value="">Pilih formulir</option>@foreach ($forms as $x)<option value="{{ $x->id }}" :selected="String(o[f[0]]) === '{{ $x->id }}'">{{ $x->name }}</option>@endforeach</select></template>
</label>
<template x-if="f[2] === 'image'"><div class="flex items-center gap-3"><template x-if="o[f[0]]"><img :src="storage + o[f[0]]" alt="" class="size-16 rounded-lg object-cover"></template><label class="btn btn-sm cursor-pointer"><x-i name="upload" /> <span x-text="o[f[0]] ? 'Ganti' : 'Pilih gambar'"></span><input type="file" class="sr-only" accept="image/*" x-on:change="unggah($event, o, f[0])"></label><button type="button" class="link text-[13px]" x-show="o[f[0]]" x-on:click="o[f[0]] = null">Hapus</button></div></template>
<template x-if="f[2] === 'products'"><div class="scroll-thin max-h-60 space-y-1.5 overflow-y-auto rounded-xl border p-3">@forelse ($products as $x)<label class="flex items-center gap-2.5"><input type="checkbox" class="check" value="{{ $x->id }}" x-model.number="o[f[0]]"> {{ $x->name }}</label>@empty<p class="text-muted">Belum ada produk.</p>@endforelse</div></template>
<p class="hint" x-show="f[3]?.hint" x-text="f[3]?.hint"></p>
