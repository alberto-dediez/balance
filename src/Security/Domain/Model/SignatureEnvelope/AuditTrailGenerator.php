<?php

declare(strict_types=1);

namespace App\Security\Domain\Model\SignatureEnvelope;

interface AuditTrailGenerator
{
    public function generate(SignatureEnvelope $envelope, string $destinationPath): void;
}
