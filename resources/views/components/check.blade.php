@props(['label', 'name', 'checked' => false, 'value' => 1, 'hint' => null])
<label class="flex items-start gap-2.5 {{ $attributes->get('class') }}">
    @if ($value === 1)<input type="hidden" name="{{ $name }}" value="0">@endif
    <input type="checkbox" class="check mt-0.5" name="{{ $name }}" value="{{ $value }}" @checked($checked) {{ $attributes->except('class') }}>
    <span><span class="font-medium">{{ $label }}</span>@if ($hint)<span class="hint block !mt-0">{{ $hint }}</span>@endif</span>
</label>
