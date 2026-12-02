<?php

declare(strict_types=1);

namespace App\Tests\Unit\Security\Domain\Model\SignatureEnvelope;

use App\Security\Domain\Model\SignatureEnvelope\AuditTrailGenerator;
use App\Security\Domain\Model\SignatureEnvelope\SignatureEnvelope;

class SpyAuditTrailGenerator implements AuditTrailGenerator
{
    /** @var list<string> */
    private array $generated = [];

    public function generate(SignatureEnvelope $envelope, string $destinationPath): void
    {
        $dir = dirname($destinationPath);

        if (!is_dir($dir)) {
            mkdir($dir, 0755, true);
        }

        file_put_contents($destinationPath, '%PDF-1.4 audit trail ' . $envelope->id());

        $this->generated[] = $destinationPath;
    }

    /** @return list<string> */
    public function generated(): array
    {
        return $this->generated;
    }
}
