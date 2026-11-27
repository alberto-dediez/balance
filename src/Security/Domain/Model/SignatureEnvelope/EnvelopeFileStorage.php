<?php

declare(strict_types=1);

namespace App\Security\Domain\Model\SignatureEnvelope;

interface EnvelopeFileStorage
{
    public function auditTrailPath(SignatureEnvelopeId $id): string;

    public function signatureTimestampPath(SignatureEnvelopeId $id, int $position): string;

    public function auditTrailTimestampPath(SignatureEnvelopeId $id): string;

    public function write(string $path, string $contents): void;
}
