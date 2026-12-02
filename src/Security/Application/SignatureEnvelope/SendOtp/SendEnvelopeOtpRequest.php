<?php

declare(strict_types=1);

namespace App\Security\Application\SignatureEnvelope\SendOtp;

use App\Security\Domain\Model\SignatureEnvelope\SigningContext;

class SendEnvelopeOtpRequest
{
    public function __construct(
        public string $tokenPlainValue,
        public SigningContext $context = new SigningContext(),
    ) {}
}
