<?php

declare(strict_types=1);

namespace App\Security\Application\SignatureEnvelope\SendOtp;

use App\Security\Domain\Model\SignatureRequest\NotificationChannel;

class SendEnvelopeOtpResponse
{
    public function __construct(
        public NotificationChannel $notificationChannel,
        public string $maskedDestination,
        public bool $alreadyVerified,
    ) {}
}
