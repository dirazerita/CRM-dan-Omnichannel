@props(['id', 'title', 'wide' => false])
{{-- Dibuka dengan $dispatch('buka', 'id') atau window.bukaModal('id') --}}
<div x-data="{ open: @js((bool) (session('modal') === $id)) }" x-on:buka.window="if ($event.detail === '{{ $id }}') { open = true; $nextTick(() => $refs.box.querySelector('input:not([type=hidden]),select,textarea')?.focus()) }" x-on:tutup.window="open = false" x-on:keydown.escape.window="open = false" x-show="open" x-cloak class="fixed inset-0 z-50 flex items-end justify-center sm:items-center" role="dialog" aria-modal="true" aria-label="{{ $title }}">
    <div class="absolute inset-0 bg-black/45" x-on:click="open = false" x-transition.opacity></div>
    <div x-ref="box" x-transition class="relative flex max-h-[92dvh] w-full flex-col rounded-t-2xl bg-panel shadow-2xl sm:rounded-2xl {{ $wide ? 'sm:max-w-3xl' : 'sm:max-w-lg' }}">
        <div class="flex items-center justify-between gap-3 border-b px-5 py-3.5">
            <h2 class="text-base font-bold">{{ $title }}</h2>
            <button type="button" class="btn btn-ghost btn-icon btn-sm" x-on:click="open = false" aria-label="Tutup"><x-i name="x" /></button>
        </div>
        <div class="scroll-thin overflow-y-auto p-5">{{ $slot }}</div>
    </div>
</div>
