<?php

declare(strict_types=1);

namespace App\Security\Application\SignatureEnvelope\Verify;

use App\Security\Domain\Model\SignatureEnvelope\EnvelopeVerification;
use App\Security\Domain\Model\SignatureEnvelope\SignatureEnvelope;

class VerifySignatureEnvelopeResponse
{
    public function __construct(
        public readonly SignatureEnvelope $envelope,
        public readonly EnvelopeVerification $verification,
    ) {}
}
