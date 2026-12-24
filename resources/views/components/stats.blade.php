@props(['cols' => 'grid-cols-2 lg:grid-cols-4'])
<div {{ $attributes->merge(['class' => 'grid gap-px overflow-hidden rounded-[0.8rem] border bg-line '.$cols]) }}>{{ $slot }}</div>
