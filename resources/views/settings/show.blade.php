<x-layout :title="$d['title']">
    <x-page :title="$d['title']" :sub="$d['sub']" :back="route('settings.index')" />
    <form method="post" enctype="multipart/form-data" action="{{ route('settings.save', $key) }}" class="card max-w-2xl space-y-5 p-5 sm:p-6" x-data="{ pilih: @js(collect($d['fields'])->where(2, 'select')->mapWithKeys(fn ($f) => [str_replace([':', '.'], '__', $f[0]) => (string) $val[$f[0]]])) }" x-on:change="$event.target.name in pilih && (pilih[$event.target.name] = $event.target.value)">@csrf
        @if ($key === 'jam')<div class="space-y-2">@foreach (\App\Support\BusinessHours::DAYS as $i => $n)<div class="flex flex-wrap items-center gap-3" x-data="{ on: @js((bool) $hours[$i]['open']) }"><label class="flex w-28 items-center gap-2.5 font-semibold"><input type="checkbox" class="check" name="jam[{{ $i }}][open]" value="1" x-model="on" @checked($hours[$i]['open'])> {{ $n }}</label><div class="flex items-center gap-2" :class="!on && 'opacity-40'"><input type="time" class="input !w-auto" name="jam[{{ $i }}][from]" value="{{ $hours[$i]['from'] }}" required aria-label="{{ $n }} buka"> sampai <input type="time" class="input !w-auto" name="jam[{{ $i }}][to]" value="{{ $hours[$i]['to'] }}" required aria-label="{{ $n }} tutup"></div><span x-show="!on" class="text-muted">Tutup</span></div>@endforeach</div>@endif
        @foreach ($d['fields'] as $f)
            @php([$k, $label, $type, $rule, $o] = $f + [4 => []])
            @php($n = str_replace([':', '.'], '__', $k)) @php($v = $val[$k]) @php($req = is_string($rule) && str_starts_with($rule, 'required'))
            @php([$wk, $wv] = explode(':', $o['when'] ?? ':'))
            @if ($wk)<div x-show="pilih['{{ str_replace('.', '__', $wk) }}'] === '{{ $wv }}'" @if ((string) ($val[$wk] ?? '') !== $wv) x-cloak @endif>@endif
            @switch($type)
                @case('textarea')<x-textarea :label="$label" :name="$n" rows="4" :value="$v" :hint="$o['hint'] ?? null" />@break
                @case('check')<x-check :label="$label" :name="$n" :checked="(bool) $v" :hint="$o['hint'] ?? null" />@break
                @case('select')<x-select :label="$label" :name="$n" :value="$v" :options="$o['options']" />@break
                @case('color')<div><label class="label" for="f-{{ $n }}">{{ $label }}</label><input id="f-{{ $n }}" type="color" name="{{ $n }}" value="{{ $v }}" class="h-10 w-20 rounded-lg border bg-panel p-1"></div>@break
                @case('file')<div>@if ($v)<img src="{{ $v }}" alt="Logo" class="mb-2 h-14 rounded-lg border bg-white p-1">@endif<x-input :label="$label" :name="$n" type="file" accept="image/*" /></div>@break
                @case('secret')<div><x-input :label="$label" :name="$n" type="password" autocomplete="off" :placeholder="$v ? 'Sudah terisi, kosongkan bila tidak diganti' : ''" :hint="$o['hint'] ?? null" />@if ($v)<label class="mt-1.5 flex items-center gap-2 text-[13px] text-muted"><input type="checkbox" class="check" name="hapus__{{ $n }}" value="1"> Hapus isinya</label>@endif</div>@break
                @default<x-input :label="$label" :name="$n" :type="$type" :step="$type === 'number' ? 'any' : null" :value="$v" :required="$req" :hint="$o['hint'] ?? null" />
            @endswitch
            @if ($wk)</div>@endif
        @endforeach
        <button class="btn btn-primary">Simpan</button>
    </form>
</x-layout>
