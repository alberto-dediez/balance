<?php

declare(strict_types=1);

namespace App\Security\Domain\Model\SignatureEnvelope;

enum SignatureEnvelopeStatus: string
{
    case Pending = 'Pending';
    case Viewed = 'Viewed';
    case PartiallySigned = 'PartiallySigned';
    case Signed = 'Signed';
    case Cancelled = 'Cancelled';
    case Expired = 'Expired';

    public function isActive(): bool
    {
        return match ($this) {
            self::Pending, self::Viewed, self::PartiallySigned => true,
            default => false,
        };
    }
}
