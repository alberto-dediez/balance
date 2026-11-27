<?php

declare(strict_types=1);

namespace App\Security\Domain\Model\SignatureEnvelope;

enum EnvelopeSignerStatus: string
{
    case Waiting = 'Waiting';
    case Pending = 'Pending';
    case Viewed = 'Viewed';
    case Signed = 'Signed';
}
