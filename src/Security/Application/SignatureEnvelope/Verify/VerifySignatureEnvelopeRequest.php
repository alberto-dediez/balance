<?php

declare(strict_types=1);

namespace App\Security\Application\SignatureEnvelope\Verify;

use App\Security\Domain\Model\SignatureEnvelope\SignatureEnvelopeId;

class VerifySignatureEnvelopeRequest
{
    public function __construct(
        public SignatureEnvelopeId $signatureEnvelopeId,
    ) {}
}
