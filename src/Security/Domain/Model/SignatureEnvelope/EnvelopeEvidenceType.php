<?php

declare(strict_types=1);

namespace App\Security\Domain\Model\SignatureEnvelope;

enum EnvelopeEvidenceType: string
{
    case Registered = 'Registered';
    case LinkSent = 'LinkSent';
    case Viewed = 'Viewed';
    case OtpSent = 'OtpSent';
    case OtpFailed = 'OtpFailed';
    case OtpVerified = 'OtpVerified';
    case Signed = 'Signed';
    case Timestamped = 'Timestamped';
    case TimestampFailed = 'TimestampFailed';
    case Completed = 'Completed';
    case Cancelled = 'Cancelled';
    case Expired = 'Expired';
}
