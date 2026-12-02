<?php

declare(strict_types=1);

namespace App\Security\Application\SignatureEnvelope\VerifyOtp;

use App\Security\Domain\Model\SignatureEnvelope\SigningContext;

class VerifyEnvelopeOtpRequest
{
    public function __construct(
        public string $tokenPlainValue,
        public string $otpCode,
        public SigningContext $context = new SigningContext(),
    ) {}
}
