<?php

declare(strict_types=1);

namespace App\Security\Application\SignatureEnvelope\Register;

use App\Security\Domain\Model\Account\AccountId;
use App\Shared\Application\CommandBus\Command;

class RegisterSignatureEnvelopeRequest implements Command
{
    /** @param list<RegisterEnvelopeSignerRequest> $signers */
    public function __construct(
        public string $documentToSignPath = '',
        public array $signers = [],
        public ?AccountId $accountId = null,
        public bool $otpRequired = true,
    ) {}
}
