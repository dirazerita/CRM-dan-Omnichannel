<?php

namespace App\Models;

use App\Models\Concerns\BelongsToWorkspace;
use Illuminate\Database\Eloquent\Model;

class MessageTemplate extends Model
{
    use BelongsToWorkspace;

    protected $guarded = [];

    protected $casts = ['buttons' => 'array', 'examples' => 'array', 'cards' => 'array'];

    public const STATUSES = ['DRAFT' => 'Draf', 'PENDING' => 'Ditinjau', 'APPROVED' => 'Disetujui', 'REJECTED' => 'Ditolak', 'PAUSED' => 'Dijeda', 'DISABLED' => 'Nonaktif'];

    public function channel()
    {
        return $this->belongsTo(Channel::class);
    }

    /** Jumlah variabel {{1}}, {{2}}, ... di badan pesan. */
    public function variableCount(): int
    {
        preg_match_all('/\{\{(\d+)\}\}/', $this->body, $m);

        return $m[1] ? max(array_map('intval', $m[1])) : 0;
    }

    /** Isi pesan keluar untuk template ini, sama untuk inbox, bot, broadcast, dan API. */
    public function message(array $vars, array $extra = []): array
    {
        $asset = fn (?string $p) => $p && ! str_starts_with($p, 'http') ? asset('storage/'.$p) : $p;
        $forms = [];
        foreach ($this->buttons ?? [] as $i => $b) {
            if (($b['type'] ?? '') === 'FLOW' && ($f = WaForm::where('external_id', $b['flow_id'] ?? '-')->first())) {
                $forms[$i] = \App\Omni\WaForms::token($f);
            }
        }

        return ['type' => 'template', 'body' => $this->render($vars), 'payload' => array_filter([
            'template' => array_filter($extra + ['name' => $this->name, 'language' => $this->language, 'vars' => $vars, 'header_type' => $this->header_type, 'header_media' => $this->header_type === 'IMAGE' ? $asset($this->header_media) : null, 'forms' => $forms,
                'cards' => collect($this->cards ?? [])->map(fn ($c) => ['image' => $asset($c['image'] ?? null), 'replies' => collect($c['buttons'] ?? [])->filter(fn ($b) => $b['type'] === 'QUICK_REPLY')->pluck('text')->all()])->all()]),
            'cards' => collect($this->cards ?? [])->map(fn ($c) => ['image' => $asset($c['image'] ?? null), 'body' => $c['body'] ?? '', 'buttons' => collect($c['buttons'] ?? [])->pluck('text')->all()])->all(),
        ])];
    }

    public function render(array $vars): string
    {
        return preg_replace_callback('/\{\{(\d+)\}\}/', fn ($m) => (string) ($vars[(int) $m[1] - 1] ?? ''), $this->body);
    }
}
