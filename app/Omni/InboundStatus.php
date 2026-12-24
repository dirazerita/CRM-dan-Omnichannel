<?php

namespace App\Omni;

/** Kabar status pesan keluar: sent, delivered, read, failed. */
class InboundStatus
{
    public function __construct(
        public string $status,
        public ?string $externalId = null,
        public ?string $error = null,
        /** Semua pesan ke pengguna ini sampai waktu tersebut (Messenger). */
        public ?string $userId = null,
        public ?int $watermarkMs = null,
        public array $meta = [],
    ) {}
}
