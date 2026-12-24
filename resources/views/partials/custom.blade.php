@foreach ($fields as $f) @php($val = old('custom.'.$f->key, $values[$f->key] ?? ''))
    <div><label class="label" for="cf-{{ $f->key }}">{{ $f->label }}@if ($f->is_required)<span class="text-bad"> *</span>@endif</label>
        @if ($f->type === 'select')<select id="cf-{{ $f->key }}" name="custom[{{ $f->key }}]" class="input" @required($f->is_required)><option value="">Belum dipilih</option>@foreach (array_filter(array_map('trim', explode("\n", (string) $f->options))) as $o)<option @selected($val === $o)>{{ $o }}</option>@endforeach</select>
        @elseif ($f->type === 'checkbox')<select id="cf-{{ $f->key }}" name="custom[{{ $f->key }}]" class="input"><option value="">Belum diisi</option><option @selected($val === 'Ya')>Ya</option><option @selected($val === 'Tidak')>Tidak</option></select>
        @else<input id="cf-{{ $f->key }}" name="custom[{{ $f->key }}]" class="input" type="{{ ['number' => 'number', 'date' => 'date'][$f->type] ?? 'text' }}" step="any" value="{{ $val }}" @required($f->is_required)>@endif</div>
@endforeach
