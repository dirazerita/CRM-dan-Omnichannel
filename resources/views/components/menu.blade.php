@props(['align' => 'right-0', 'label' => 'Menu'])
{{-- Posisi tetap di layar supaya tidak terpotong di dalam tabel yang bisa digeser. --}}
<div class="relative inline-block" x-data="menu()" x-on:click.outside="open = false" x-on:keydown.escape="open = false" x-on:scroll.window.capture="open = false">
    <button type="button" x-ref="btn" x-on:click="toggle()" :aria-expanded="open" aria-label="{{ $label }}" {{ $attributes->merge(['class' => 'btn btn-ghost btn-icon btn-sm']) }}>{{ $trigger ?? '' }}@unless (isset($trigger))<x-i name="ellipsis" />@endunless</button>
    <div class="menu !fixed" x-ref="menu" :style="pos" x-show="open" x-cloak x-on:click="open = false">{{ $slot }}</div>
</div>
