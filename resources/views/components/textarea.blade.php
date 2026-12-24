@props(['label' => null, 'name', 'value' => null, 'hint' => null, 'required' => false, 'rows' => 3])
<x-field :label="$label" :name="$name" :hint="$hint" :required="$required" class="{{ $attributes->get('wrap') }}">
    <textarea id="f-{{ $name }}" name="{{ $name }}" rows="{{ $rows }}" @required($required) {{ $attributes->except('wrap')->merge(['class' => 'input']) }}>{{ old(str_replace(['[', ']'], ['.', ''], $name), $value) }}</textarea>
</x-field>
