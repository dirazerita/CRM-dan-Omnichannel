@php($t = $c->voicemail_url && $c->status === 'no-answer' ? ['Pesan suara', 'badge-info'] : [\App\Models\Call::STATUSES[$c->status] ?? $c->status, ['completed' => 'badge-good', 'no-answer' => 'badge-warn', 'failed' => 'badge-bad'][$c->status] ?? 'badge-info'])
<span class="badge {{ $t[1] }}">{{ $t[0] }}</span>
