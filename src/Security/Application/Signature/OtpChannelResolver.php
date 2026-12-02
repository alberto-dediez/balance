<?php

declare(strict_types=1);

namespace App\Security\Application\Signature;

use App\Security\Domain\Model\SignatureEnvelope\ContactMasker;
use App\Security\Domain\Model\SignatureRequest\NotificationChannel;
use App\Security\Domain\Model\SignatureRequest\Signer;

class OtpChannelResolver
{
    public function __construct(
        private bool $smsEnabled = false,
        private bool $whatsappEnabled = false,
    ) {}

    public function channel(Signer $signer): NotificationChannel
    {
        $channel = $signer->notificationChannel();

        if (NotificationChannel::Sms === $channel || NotificationChannel::Whatsapp === $channel) {
            return $channel;
        }

        if (null !== $signer->phone()) {
            if ($this->smsEnabled) {
                return NotificationChannel::Sms;
            }

            if ($this->whatsappEnabled) {
                return NotificationChannel::Whatsapp;
            }
        }

        return NotificationChannel::Email;
    }

    public function maskedDestination(NotificationChannel $channel, Signer $signer): string
    {
        if ((NotificationChannel::Sms === $channel || NotificationChannel::Whatsapp === $channel) && null !== $signer->phone()) {
            return ContactMasker::maskPhone($signer->phone());
        }

        if (null !== $signer->email()) {
            return ContactMasker::maskEmail($signer->email());
        }

        return '';
    }
}
