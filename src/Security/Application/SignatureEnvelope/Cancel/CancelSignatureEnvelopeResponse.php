<?php

declare(strict_types=1);

namespace App\Security\Application\SignatureEnvelope\Cancel;

use App\Security\Domain\Model\SignatureEnvelope\SignatureEnvelopeId;
use App\Shared\Application\CommandBus\CommandResponse;

class CancelSignatureEnvelopeResponse implements CommandResponse
{
    public function __construct(public SignatureEnvelopeId $signatureEnvelopeId) {}
}
