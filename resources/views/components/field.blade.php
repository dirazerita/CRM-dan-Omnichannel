@props(['label' => null, 'name' => null, 'hint' => null, 'required' => false])
<div {{ $attributes->only('class') }}>
    @if ($label)<label class="label" @if($name) for="f-{{ $name }}" @endif>{{ $label }}@if ($required)<span class="text-bad" title="wajib diisi"> *</span>@endif</label>@endif
    {{ $slot }}
    @if ($hint)<p class="hint">{{ $hint }}</p>@endif
    @if ($name) @error(str_replace(['[', ']'], ['.', ''], $name))<p class="mt-1 text-[12.5px] font-medium text-bad">{{ $message }}</p>@enderror @endif
</div>
