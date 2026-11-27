<?php

declare(strict_types=1);

namespace App\Security\Application\SignatureEnvelope\Register;

use App\Security\Domain\Model\SignatureRequest\NotificationChannel;
use App\Shared\Domain\Model\Locale\Locale;

class RegisterEnvelopeSignerRequest
{
    public function __construct(
        public string $name = '',
        public Locale $locale = Locale::Spanish,
        public NotificationChannel $notificationChannel = NotificationChannel::Email,
        public ?string $email = null,
        public ?string $phone = null,
    ) {}
}
