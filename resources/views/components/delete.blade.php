@props(['action', 'text' => 'Hapus', 'confirm' => 'Hapus data ini? Tindakan ini tidak bisa dibatalkan.', 'class' => 'menu-item text-bad'])
<form method="post" action="{{ $action }}" x-on:submit="if (!confirm(@js($confirm))) $event.preventDefault()">@csrf @method('DELETE')<button class="{{ $class }}"><x-i name="trash-2" /> {{ $text }}</button></form>
