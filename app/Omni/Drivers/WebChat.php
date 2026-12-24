<?php

namespace App\Omni\Drivers;

use App\Models\Conversation;
use App\Models\Message;
use Illuminate\Support\Str;

/** Live chat bawaan. Pesan dibaca langsung oleh widget, jadi tidak ada pengiriman ke luar. */
class WebChat extends Driver
{
    public function send(Message $message, Conversation $conversation): ?string
    {
        return 'web-'.Str::uuid();
    }

    public function test(): string
    {
        return 'Live chat siap. Tempel kode widget di website Anda.';
    }
}
