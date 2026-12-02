<?php

declare(strict_types=1);

namespace App\Tests\Unit\Security\Domain\Model\SignatureEnvelope;

use App\Security\Domain\Model\SignatureEnvelope\EnvelopeSigner;
use App\Security\Domain\Model\SignatureRequest\Signer;
use App\Shared\Domain\Event\DomainEventPublisher;
use App\Shared\Domain\Model\Locale\Locale;
use PHPUnit\Framework\TestCase;

class SignatureEnvelopeSealTest extends TestCase
{
    protected function setUp(): void
    {
        DomainEventPublisher::instance()->reset();
    }

    public function testAllSealsAreValidAfterThreeSignatures(): void
    {
        $envelope = SignatureEnvelopeMother::registered(3);
        SignatureEnvelopeMother::signAll($envelope);

        $this->assertSame([1 => true, 2 => true, 3 => true], $envelope->verifySeals(SignatureEnvelopeMother::APP_SECRET));
    }

    public function testChangingTheNameOfTheSecondSignerInvalidatesItAndTheNext(): void
    {
        $envelope = SignatureEnvelopeMother::registered(3);
        SignatureEnvelopeMother::signAll($envelope);

        $signer = $envelope->signerAt(2);
        $this->assertNotNull($signer);
        $this->setProperty($signer, 'signer', new Signer(name: 'Tampered', locale: Locale::Spanish, email: 'signer2@example.com'));

        $this->assertSame([1 => true, 2 => false, 3 => false], $envelope->verifySeals(SignatureEnvelopeMother::APP_SECRET));
    }

    public function testChangingTheIpOfTheSecondSignerInvalidatesItAndTheNext(): void
    {
        $envelope = SignatureEnvelopeMother::registered(3);
        SignatureEnvelopeMother::signAll($envelope);

        $signer = $envelope->signerAt(2);
        $this->assertNotNull($signer);
        $this->setProperty($signer, 'signedIp', '10.0.0.1');

        $this->assertSame([1 => true, 2 => false, 3 => false], $envelope->verifySeals(SignatureEnvelopeMother::APP_SECRET));
    }

    public function testChangingTheDateOfTheSecondSignerInvalidatesItAndTheNext(): void
    {
        $envelope = SignatureEnvelopeMother::registered(3);
        SignatureEnvelopeMother::signAll($envelope);

        $signer = $envelope->signerAt(2);
        $this->assertNotNull($signer);
        $this->setProperty($signer, 'signedAt', new \DateTimeImmutable('2020-01-01 10:00:00'));

        $this->assertSame([1 => true, 2 => false, 3 => false], $envelope->verifySeals(SignatureEnvelopeMother::APP_SECRET));
    }

    public function testAnotherSecretInvalidatesEverySeal(): void
    {
        $envelope = SignatureEnvelopeMother::registered(3);
        SignatureEnvelopeMother::signAll($envelope);

        $this->assertSame([1 => false, 2 => false, 3 => false], $envelope->verifySeals('another-secret'));
    }

    private function setProperty(EnvelopeSigner $signer, string $property, mixed $value): void
    {
        $reflection = new \ReflectionProperty(EnvelopeSigner::class, $property);
        $reflection->setValue($signer, $value);
    }
}
