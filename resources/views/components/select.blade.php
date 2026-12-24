@props(['label' => null, 'name', 'value' => null, 'options' => [], 'empty' => null, 'hint' => null, 'required' => false])
<x-field :label="$label" :name="$name" :hint="$hint" :required="$required" class="{{ $attributes->get('wrap') }}">
    <select id="f-{{ $name }}" name="{{ $name }}" @required($required) {{ $attributes->except('wrap')->merge(['class' => 'input']) }}>
        @if ($empty !== null)<option value="">{{ $empty }}</option>@endif
        @foreach ($options as $k => $v)<option value="{{ $k }}" @selected((string) old(str_replace(['[', ']'], ['.', ''], $name), $value) === (string) $k)>{{ $v }}</option>@endforeach
    </select>
</x-field>
