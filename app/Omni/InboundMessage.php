<?php

namespace App\Omni;

use Carbon\CarbonInterface;

/** Pesan masuk dalam bentuk seragam, apa pun kanalnya. */
class InboundMessage
{
    public function __construct(
        public string $userId,
        public ?string $externalId = null,
        public string $type = 'text',
        public ?string $text = null,
        /** @var array<int, array{type?:string,url?:string,media_id?:string,mime?:string,name?:string,path?:string,size?:int}> */
        public array $attachments = [],
        public array $payload = [],
        public ?string $name = null,
        public ?string $username = null,
        public ?string $phone = null,
        public ?string $email = null,
        public ?string $avatar = null,
        public ?CarbonInterface $at = null,
        public ?string $replyTo = null,
        public ?array $referral = null,
        public string $kind = 'dm',
        public ?string $threadId = null,
        public ?string $subject = null,
        /** Pesan yang diketik penjual langsung dari aplikasi asli kanalnya. */
        public bool $isEcho = false,
        public ?string $echoOf = null,
        public array $meta = [],
    ) {}
}
