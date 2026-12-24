@props(['config', 'height' => 'h-56', 'label' => 'Grafik'])
<div {{ $attributes->merge(['class' => 'relative '.$height]) }} x-data="grafik(@js($config))"><canvas role="img" aria-label="{{ $label }}"></canvas></div>
