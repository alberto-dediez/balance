<?php

declare(strict_types=1);

namespace App\Security\Application\SignatureEnvelope\View;

use App\Security\Domain\Model\SignatureEnvelope\EnvelopeSigner;
use App\Security\Domain\Model\SignatureEnvelope\SignatureEnvelope;

class ViewSignatureEnvelopeResponse
{
    public function __construct(
        public readonly SignatureEnvelope $envelope,
        public readonly EnvelopeSigner $signer,
        public readonly bool $alreadySigned = false,
    ) {}
}
