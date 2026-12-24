<x-layout :title="$d['title']">
    <div x-data="{ row: @js($blank), rows: @js($edit), blank: @js($blank), key: 0, open(id) { this.row = JSON.parse(JSON.stringify(id ? this.rows[id] : this.blank)); this.key++; bukaModal('ubah'); } }">
    <x-page :title="$d['title']" :sub="$d['sub']" :back="route($d['back'])"><button type="button" class="btn btn-primary" x-on:click="open(null)"><x-i name="plus" /> Tambah {{ $d['one'] }}</button></x-page>
    <div class="card overflow-x-auto">
        @if ($rows->isEmpty())
            <x-empty :icon="$d['icon']" :title="'Belum ada '.$d['one']" />
        @else
        <table class="tbl"><thead><tr>@foreach (array_keys($d['cols']) as $c)<th>{{ $c }}</th>@endforeach<th class="w-px"></th></tr></thead><tbody>
            @foreach ($rows as $r)<tr>
                @foreach ($d['cols'] as $f) @php($v = $f($r))
                    <td class="{{ $loop->first ? 'font-medium' : '' }}">@if (is_array($v) && isset($v['tag']))<x-tag :tag="$v['tag']" />@elseif (is_array($v) && isset($v['dot']))<span class="flex items-center gap-2"><span class="size-2.5 rounded-full" style="background: {{ $v['dot'] }}"></span>{{ $v['text'] }}</span>@elseif (is_array($v) && isset($v['copy']))<button type="button" class="link inline-flex items-center gap-1.5" x-on:click="salin(@js($v['copy']))">{{ preg_replace('#^https?://#', '', $v['copy']) }} <x-i name="copy" class="size-3.5" /></button>@else{{ $v }}@endif</td>
                @endforeach
                <td class="whitespace-nowrap text-right"><span class="inline-flex items-center gap-1">@if (($d['extra'] ?? '') === 'qr')<button type="button" class="btn btn-ghost btn-icon btn-sm" x-on:click="$dispatch('buka', 'qr'); $nextTick(() => gambarQr($refs.qr, @js(route('public.link', $r->code))))" aria-label="Lihat kode QR"><x-i name="qr-code" /></button>@endif<button type="button" class="btn btn-ghost btn-icon btn-sm" x-on:click="open({{ $r->id }})" aria-label="Ubah"><x-i name="pencil" /></button><x-delete :action="route('kelola.destroy', [$key, $r->id])" text="" class="btn btn-ghost btn-icon btn-sm text-bad" /></span></td>
            </tr>@endforeach
        </tbody></table>
        @endif
    </div>
    {{ $rows->links() }}
    @if (($d['extra'] ?? '') === 'qr')<x-modal id="qr" title="Kode QR"><canvas x-ref="qr" class="mx-auto rounded-lg bg-white"></canvas><p class="mt-3 text-center text-muted">Klik kanan atau tahan gambar untuk menyimpannya.</p></x-modal>@endif
    <x-modal id="ubah" :title="ucfirst($d['one'])" :wide="$d['wide'] ?? false">
        <template x-for="k in [key]" :key="k"><form method="post" :action="row.id ? '{{ route('kelola.store', $key) }}/' + row.id : '{{ route('kelola.store', $key) }}'" class="space-y-4">@csrf
            <input type="hidden" name="_method" value="PUT" :disabled="!row.id">
            @foreach ($d['fields'] as $f) @php([$n, $label, $type, , $o] = $f + [4 => []])
                <div>
                    @unless ($type === 'check')<label class="label" for="i-{{ $n }}">{{ $label }}</label>@endunless
                    @switch($type)
                        @case('textarea')<textarea id="i-{{ $n }}" name="{{ $n }}" class="input" rows="4" x-model="row.{{ $n }}"></textarea>@break
                        @case('select')<select id="i-{{ $n }}" name="{{ $n }}" class="input" x-model="row.{{ $n }}">@foreach ($o['options'] as $k => $v)<option value="{{ $k }}">{{ $v }}</option>@endforeach</select>@break
                        @case('check')<label class="flex items-center gap-2.5 font-medium"><input type="hidden" name="{{ $n }}" value="0"><input type="checkbox" class="check" name="{{ $n }}" value="1" x-model="row.{{ $n }}"> {{ $label }}</label>@break
                        @case('checks')<div class="scroll-thin grid max-h-56 gap-1.5 overflow-y-auto rounded-lg border p-3 {{ ($d['wide'] ?? false) ? 'sm:grid-cols-2' : '' }}">@foreach ($o['options'] as $k => $v)<label class="flex items-center gap-2"><input type="checkbox" class="check" name="{{ $n }}[]" value="{{ $k }}" :checked="(row.{{ $n }} || []).map(String).includes('{{ $k }}')"> {{ $v }}</label>@endforeach</div>@break
                        @case('actions')<div x-data="actionsEditor(row.{{ $n }}, @js($meta))">@include('partials.actions', ['name' => $n])</div>@break
                        @case('steps')<div x-data="stepsEditor(row.{{ $n }})" class="space-y-2"><template x-for="(s, i) in rows" :key="i"><div class="rounded-xl border bg-soft p-3"><div class="mb-2 flex flex-wrap items-center gap-2"><b x-text="'Pesan ' + (i + 1)"></b> setelah <input type="number" min="0" class="input !w-20" :name="`{{ $n }}[${i}][days]`" x-model="s.days" aria-label="Hari"> hari <input type="number" min="0" max="23" class="input !w-20" :name="`{{ $n }}[${i}][hours]`" x-model="s.hours" aria-label="Jam"> jam<button type="button" class="btn btn-ghost btn-icon btn-sm ml-auto text-bad" x-show="rows.length > 1" x-on:click="rows.splice(i, 1)" aria-label="Hapus langkah"><x-i name="trash-2" /></button></div><textarea class="input" :name="`{{ $n }}[${i}][body]`" x-model="s.body" placeholder="Isi pesan" aria-label="Isi pesan"></textarea><select class="input mt-2" :name="`{{ $n }}[${i}][template_id]`" x-model="s.template_id" aria-label="Template"><option value="">Tanpa template</option>@foreach ($o['templates'] as $k => $v)<option value="{{ $k }}">Template: {{ $v }}</option>@endforeach</select></div></template><button type="button" class="btn btn-sm" x-on:click="add()"><x-i name="plus" /> Tambah pesan</button><p class="hint">WhatsApp resmi mewajibkan template bila pelanggan tidak menulis dalam 24 jam terakhir.</p></div>@break
                        @default<input id="i-{{ $n }}" name="{{ $n }}" type="{{ $type }}" class="input {{ $type === 'color' ? '!h-10 !w-20 !p-1' : '' }}" x-model="row.{{ $n }}" @if($type === 'number') step="{{ $o['step'] ?? 'any' }}" @endif>
                    @endswitch
                    @isset($o['hint'])<p class="hint">{{ $o['hint'] }}</p>@endisset
                </div>
            @endforeach
            <button class="btn btn-primary w-full">Simpan</button>
        </form></template>
    </x-modal>
    </div>
</x-layout>
