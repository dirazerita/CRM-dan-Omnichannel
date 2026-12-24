@props(['align' => 'right-0', 'label' => 'Menu'])
<div class="relative" x-data="{ open: false }" x-on:click.outside="open = false" x-on:keydown.escape="open = false">
    <button type="button" x-on:click="open = !open" :aria-expanded="open" aria-label="{{ $label }}" {{ $attributes->merge(['class' => 'btn btn-ghost btn-icon btn-sm']) }}>{{ $trigger ?? '' }}@unless (isset($trigger))<x-i name="ellipsis" />@endunless</button>
    <div class="menu {{ $align }} mt-1" x-show="open" x-cloak x-transition.opacity x-on:click="open = false">{{ $slot }}</div>
</div>
