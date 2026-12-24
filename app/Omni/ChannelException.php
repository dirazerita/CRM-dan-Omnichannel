<?php

namespace App\Omni;

use RuntimeException;

/** Kegagalan kirim yang sudah diterjemahkan ke bahasa yang dipahami pengguna. */
class ChannelException extends RuntimeException
{
    public function __construct(string $message, public bool $retryable = false, public bool $needsReconnect = false)
    {
        parent::__construct($message);
    }
}
