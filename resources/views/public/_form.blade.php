<form method="post" action="{{ $action }}" class="card space-y-4 p-5 sm:p-6">@csrf<div class="absolute -left-[9999px]" aria-hidden="true"><input name="situs_web" tabindex="-1" autocomplete="off"></div>
        @foreach ($f->fields as $x) @php($need = ! empty($x['required']))
            @switch($x['type'])
                @case('textarea')<x-textarea :label="$x['label']" :name="$x['key']" rows="4" :required="$need" />@break
                @case('select')<x-select :label="$x['label']" :name="$x['key']" :required="$need" :options="collect(preg_split('/\r?\n/', (string) ($x['options'] ?? '')))->map(fn ($o) => trim($o))->filter()->mapWithKeys(fn ($o) => [$o => $o])" empty="Pilih" />@break
                @case('checkbox')<x-check :label="$x['label']" :name="$x['key']" />@break
                @default<x-input :label="$x['label']" :name="$x['key']" :required="$need" :type="['phone' => 'tel', 'email' => 'email', 'number' => 'number', 'date' => 'date'][$x['type']] ?? 'text'" />
            @endswitch
        @endforeach
        <button class="btn btn-primary w-full">Kirim</button></form>
