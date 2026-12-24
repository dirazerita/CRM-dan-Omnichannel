<?php

namespace App\Models;

use App\Models\Concerns\BelongsToWorkspace;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

class Message extends Model
{
    use BelongsToWorkspace;

    protected $guarded = [];

    protected $casts = [
        'attachments' => 'array', 'payload' => 'array', 'reactions' => 'array', 'is_simulated' => 'boolean',
        'scheduled_at' => 'datetime', 'sent_at' => 'datetime', 'delivered_at' => 'datetime', 'read_at' => 'datetime',
    ];

    protected static function booted(): void
    {
        static::creating(fn (self $m) => $m->uuid ??= (string) Str::uuid());
    }

    public function conversation()
    {
        return $this->belongsTo(Conversation::class);
    }

    public function channel()
    {
        return $this->belongsTo(Channel::class);
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function replyTo()
    {
        return $this->belongsTo(self::class, 'reply_to_id');
    }

    /** Teks singkat untuk daftar percakapan dan notifikasi. */
    public function preview(): string
    {
        $label = ['image' => 'Foto', 'video' => 'Video', 'audio' => 'Pesan suara', 'file' => 'Dokumen', 'location' => 'Lokasi', 'contact' => 'Kontak', 'sticker' => 'Stiker', 'product' => 'Produk', 'order' => 'Pesanan', 'template' => 'Template'][$this->type] ?? '';
        $body = trim(strip_tags((string) $this->body));

        return Str::limit($body !== '' ? $body : ($label ?: 'Pesan'), 120);
    }
}
