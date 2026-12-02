<?php

declare(strict_types=1);

namespace App\Security\Application\SignatureEnvelope\List;

use App\Security\Domain\Model\SignatureEnvelope\SignatureEnvelope;

class ListSignatureEnvelopesResponse
{
    /** @param array<SignatureEnvelope> $signatureEnvelopes */
    public function __construct(public array $signatureEnvelopes = [], public int $totalResults = 0) {}
}
