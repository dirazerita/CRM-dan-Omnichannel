<?php

namespace App\Omni\Drivers;

use App\Models\Conversation;
use App\Models\Message;
use Illuminate\Support\Str;

/** Kanal contoh: tidak ada pesan yang benar-benar keluar dari aplikasi. */
class Demo extends Driver
{
    public function send(Message $message, Conversation $conversation): ?string
    {
        return 'demo-'.Str::uuid();
    }

    public function test(): string
    {
        return 'Mode demo. Isi kunci akses lalu matikan mode demo untuk memakai kanal asli.';
    }
}
