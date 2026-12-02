<?php

declare(strict_types=1);

namespace App\Security\Application\SignatureEnvelope\Register;

use App\Security\Domain\Model\SignatureEnvelope\SignatureEnvelopeId;
use App\Security\Domain\Model\SignatureEnvelope\SignatureEnvelopeStatus;
use App\Shared\Application\CommandBus\CommandResponse;

class RegisterSignatureEnvelopeResponse implements CommandResponse
{
    public function __construct(
        public SignatureEnvelopeId $signatureEnvelopeId,
        public string $tokenPlainValue,
        public SignatureEnvelopeStatus $status,
    ) {}
}
