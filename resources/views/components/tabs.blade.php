@props(['items'])
<nav class="mb-4 flex gap-1 overflow-x-auto border-b" aria-label="Bagian halaman">@foreach ($items as [$label, $url, $on])<a href="{{ $url }}" @class(['whitespace-nowrap border-b-2 px-3 py-2 font-semibold', 'border-brand text-brand-text' => $on, 'border-transparent text-muted hover:text-ink' => ! $on]) @if ($on) aria-current="page" @endif>{{ $label }}</a>@endforeach</nav>
