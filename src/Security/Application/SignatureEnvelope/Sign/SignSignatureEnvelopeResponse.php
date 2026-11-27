<?php

declare(strict_types=1);

namespace App\Security\Application\SignatureEnvelope\Sign;

use App\Security\Domain\Model\SignatureEnvelope\EnvelopeSigner;
use App\Security\Domain\Model\SignatureEnvelope\SignatureEnvelope;

class SignSignatureEnvelopeResponse
{
    public function __construct(
        public readonly SignatureEnvelope $envelope,
        public readonly EnvelopeSigner $signer,
    ) {}
}
