<?php

declare(strict_types=1);

namespace App\Security\Application\SignatureEnvelope\Cancel;

use App\Security\Domain\Model\SignatureEnvelope\SignatureEnvelopeId;
use App\Shared\Application\CommandBus\Command;

class CancelSignatureEnvelopeRequest implements Command
{
    public function __construct(public SignatureEnvelopeId $signatureEnvelopeId) {}
}
