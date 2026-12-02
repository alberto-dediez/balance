<?php

declare(strict_types=1);

namespace App\Security\Application\SignatureEnvelope\View;

use App\Security\Domain\Model\SignatureEnvelope\SigningContext;

class ViewSignatureEnvelopeRequest
{
    public function __construct(
        public string $tokenPlainValue,
        public SigningContext $context = new SigningContext(),
    ) {}
}
