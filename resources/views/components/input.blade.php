@props(['label' => null, 'name', 'value' => null, 'type' => 'text', 'hint' => null, 'required' => false])
<x-field :label="$label" :name="$name" :hint="$hint" :required="$required" class="{{ $attributes->get('wrap') }}">
    <input id="f-{{ $name }}" name="{{ $name }}" type="{{ $type }}" @if($type !== 'password') value="{{ old(str_replace(['[', ']'], ['.', ''], $name), $value) }}" @endif @required($required) {{ $attributes->except('wrap')->merge(['class' => 'input']) }}>
</x-field>
