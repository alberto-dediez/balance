<?php

declare(strict_types=1);

namespace App\Security\Application\SignatureEnvelope\Expire;

use App\Shared\Application\CommandBus\CommandResponse;

class ExpireSignatureEnvelopesResponse implements CommandResponse
{
    public function __construct(
        public int $expired,
    ) {}
}
