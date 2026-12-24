<x-public :title="$f->headline ?: $f->name" :ws="$ws" narrow>
    @if ($embed)<style>header { display: none }</style>@endif
    @if (session('selesai'))<div class="card p-8 text-center"><x-i name="circle-check" class="mx-auto !size-12 text-good" /><p class="mt-3 text-lg font-bold">{{ $f->settings['thanks'] ?? 'Terima kasih. Data Anda sudah kami terima.' }}</p></div>
    @else<h1 class="text-2xl font-bold tracking-tight">{{ $f->headline ?: $f->name }}</h1>@if ($f->description)<p class="mt-2 text-muted">{{ $f->description }}</p>@endif
    <div class="mt-5">@include('public._form', ['action' => ''])</div>@endif
</x-public>
