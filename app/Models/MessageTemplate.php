<?php

namespace App\Models;

use App\Models\Concerns\BelongsToWorkspace;
use Illuminate\Database\Eloquent\Model;

class MessageTemplate extends Model
{
    use BelongsToWorkspace;

    protected $guarded = [];

    protected $casts = ['buttons' => 'array', 'examples' => 'array'];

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

    public function render(array $vars): string
    {
        return preg_replace_callback('/\{\{(\d+)\}\}/', fn ($m) => (string) ($vars[(int) $m[1] - 1] ?? ''), $this->body);
    }
}
