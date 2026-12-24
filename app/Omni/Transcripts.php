<?php

namespace App\Omni;

use App\Ai\Transcriber;
use App\Models\Message;

/** Pesan suara ditulis menjadi teks sebelum bot, AI, dan otomasi membacanya. */
class Transcripts
{
    public static function write(Message $m, bool $force = false): bool
    {
        $a = $m->attachments[0] ?? null;
        if (($a['type'] ?? '') !== 'audio' || empty($a['path']) || filled($m->body) || (! $force && $m->direction !== 'in') || ! Transcriber::on()) {
            return false;
        }
        try {
            $text = Transcriber::file($a['path']);
        } catch (\Throwable $e) {
            report($e);
            if ($force) {
                throw new ChannelException($e->getMessage());
            }

            return false;
        }
        if ($text === '') {
            return false;
        }
        $m->update(['body' => mb_substr($text, 0, 20000), 'payload' => array_merge($m->payload ?? [], ['transcribed' => true])]);
        if ($m->conversation && $m->conversation->last_direction === $m->direction) {
            $m->conversation->update(['last_preview' => $m->preview()]);
        }

        return true;
    }
}
