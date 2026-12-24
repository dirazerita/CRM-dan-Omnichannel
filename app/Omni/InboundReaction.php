<?php

namespace App\Omni;

class InboundReaction
{
    public function __construct(public string $externalId, public ?string $emoji, public string $userId) {}
}
