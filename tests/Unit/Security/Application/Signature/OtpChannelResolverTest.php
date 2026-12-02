<?php

declare(strict_types=1);

namespace App\Tests\Unit\Security\Application\Signature;

use App\Security\Application\Signature\OtpChannelResolver;
use App\Security\Domain\Model\SignatureRequest\NotificationChannel;
use App\Security\Domain\Model\SignatureRequest\Signer;
use App\Shared\Domain\Model\Locale\Locale;
use PHPUnit\Framework\TestCase;

class OtpChannelResolverTest extends TestCase
{
    public function testEmailSignerWithPhoneUsesSmsWhenEnabled(): void
    {
        $this->assertSame(NotificationChannel::Sms, (new OtpChannelResolver(smsEnabled: true))->channel($this->signer(NotificationChannel::Email)));
    }

    public function testEmailSignerWithPhoneUsesWhatsappWhenOnlyWhatsappIsEnabled(): void
    {
        $this->assertSame(NotificationChannel::Whatsapp, (new OtpChannelResolver(whatsappEnabled: true))->channel($this->signer(NotificationChannel::Email)));
    }

    public function testEmailSignerWithoutPhoneUsesEmail(): void
    {
        $this->assertSame(NotificationChannel::Email, (new OtpChannelResolver(true, true))->channel($this->signer(NotificationChannel::Email, null)));
    }

    public function testPhoneChannelsAreKept(): void
    {
        $this->assertSame(NotificationChannel::Whatsapp, (new OtpChannelResolver())->channel($this->signer(NotificationChannel::Whatsapp)));
    }

    public function testMasksThePhoneForPhoneChannelsAndTheEmailOtherwise(): void
    {
        $resolver = new OtpChannelResolver();
        $signer = $this->signer(NotificationChannel::Email);

        $this->assertSame('*********001', $resolver->maskedDestination(NotificationChannel::Whatsapp, $signer));
        $this->assertSame('s*****@example.com', $resolver->maskedDestination(NotificationChannel::Email, $signer));
    }

    private function signer(NotificationChannel $channel, ?string $phone = '+34600000001'): Signer
    {
        return new Signer(
            name: 'Signer',
            locale: Locale::Spanish,
            email: 'signer@example.com',
            phone: $phone,
            notificationChannel: $channel,
        );
    }
}
