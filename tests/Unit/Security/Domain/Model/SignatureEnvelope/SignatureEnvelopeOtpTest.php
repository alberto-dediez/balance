<?php

declare(strict_types=1);

namespace App\Tests\Unit\Security\Domain\Model\SignatureEnvelope;

use App\Security\Domain\Model\SignatureEnvelope\EnvelopeEvidenceType;
use App\Security\Domain\Model\SignatureEnvelope\SignatureEnvelope;
use App\Security\Domain\Model\SignatureEnvelope\SignatureEnvelopeOtpFailed;
use App\Security\Domain\Model\SignatureEnvelope\SignatureEnvelopeOtpRequested;
use App\Security\Domain\Model\SignatureEnvelope\SignatureEnvelopeOtpVerified;
use App\Security\Domain\Model\SignatureRequest\NotificationChannel;
use App\Security\Domain\Model\SignatureRequest\OtpChallenge;
use App\Security\Domain\Model\SignatureRequest\Token;
use App\Shared\Domain\Event\DomainEventPublisher;
use App\Tests\Unit\Shared\Domain\Event\SpyDomainEventSubscriber;
use PHPUnit\Framework\TestCase;

class SignatureEnvelopeOtpTest extends TestCase
{
    private const string SECRET = SignatureEnvelopeMother::APP_SECRET;

    private SpyDomainEventSubscriber $spy;

    protected function setUp(): void
    {
        DomainEventPublisher::instance()->reset();
        $this->spy = new SpyDomainEventSubscriber();
    }

    public function testSendOtpStoresTheChallengeOnTheCurrentSigner(): void
    {
        $envelope = SignatureEnvelopeMother::registered(2);
        $challenge = OtpChallenge::generate(self::SECRET);

        $envelope->sendOtp($this->tokenHash($envelope), $challenge, NotificationChannel::Email, SignatureEnvelopeMother::context());

        $this->assertSame($challenge->codeHash(), $envelope->signerAt(1)?->otpChallenge()?->codeHash());
        $this->assertNull($envelope->signerAt(2)?->otpChallenge());
        $this->assertInstanceOf(SignatureEnvelopeOtpRequested::class, $this->spy->lastEvent());
        $this->assertContains(EnvelopeEvidenceType::OtpSent, $this->evidenceTypes($envelope));
    }

    public function testWrongCodeRecordsAFailure(): void
    {
        $envelope = SignatureEnvelopeMother::registered(1);
        $tokenHash = $this->tokenHash($envelope);
        $envelope->sendOtp($tokenHash, OtpChallenge::generate(self::SECRET), NotificationChannel::Email, SignatureEnvelopeMother::context());

        $verified = $envelope->verifyOtp($tokenHash, '000000', self::SECRET, SignatureEnvelopeMother::context());

        $this->assertFalse($verified);
        $this->assertInstanceOf(SignatureEnvelopeOtpFailed::class, $this->spy->lastEvent());
        $this->assertSame(2, $this->spy->lastEvent()->attemptsLeft());
        $this->assertSame(1, $envelope->signerAt(1)?->otpChallenge()?->attempts());
        $this->assertContains(EnvelopeEvidenceType::OtpFailed, $this->evidenceTypes($envelope));
    }

    public function testRightCodeVerifiesTheSigner(): void
    {
        $envelope = SignatureEnvelopeMother::registered(1);
        $tokenHash = $this->tokenHash($envelope);
        $challenge = OtpChallenge::generate(self::SECRET);
        $envelope->sendOtp($tokenHash, $challenge, NotificationChannel::Email, SignatureEnvelopeMother::context());

        $verified = $envelope->verifyOtp($tokenHash, $challenge->plainCode(), self::SECRET, SignatureEnvelopeMother::context());

        $this->assertTrue($verified);
        $this->assertTrue($envelope->signerAt(1)?->isOtpVerified());
        $this->assertInstanceOf(SignatureEnvelopeOtpVerified::class, $this->spy->lastEvent());
        $this->assertContains(EnvelopeEvidenceType::OtpVerified, $this->evidenceTypes($envelope));
    }

    public function testVerifiedCodeOfTheFirstSignerDoesNotApplyToTheSecond(): void
    {
        $envelope = SignatureEnvelopeMother::registered(2);
        $tokenHash = $this->tokenHash($envelope);
        $challenge = OtpChallenge::generate(self::SECRET);
        $envelope->sendOtp($tokenHash, $challenge, NotificationChannel::Email, SignatureEnvelopeMother::context());
        $envelope->verifyOtp($tokenHash, $challenge->plainCode(), self::SECRET, SignatureEnvelopeMother::context());

        SignatureEnvelopeMother::signCurrent($envelope);

        $this->assertTrue($envelope->signerAt(1)?->isOtpVerified());
        $this->assertFalse($envelope->signerAt(2)?->isOtpVerified());
        $this->assertFalse($envelope->verifyOtp($this->tokenHash($envelope), $challenge->plainCode(), self::SECRET, SignatureEnvelopeMother::context()));
    }

    public function testOtpRequestedPayloadDoesNotContainTheCode(): void
    {
        $envelope = SignatureEnvelopeMother::registered(1);
        $challenge = OtpChallenge::generate(self::SECRET);
        $envelope->sendOtp($this->tokenHash($envelope), $challenge, NotificationChannel::Sms, SignatureEnvelopeMother::context());

        $event = $this->spy->lastEvent();
        $this->assertInstanceOf(SignatureEnvelopeOtpRequested::class, $event);

        $encoded = (string) json_encode($event->payload());
        $this->assertStringNotContainsString($challenge->plainCode(), $encoded);
        $this->assertStringNotContainsString('+34600000001', $encoded);
        $this->assertSame('*********001', $event->maskedDestination());
        $this->assertSame('+34600000001', $event->actualDestination());
    }

    private function tokenHash(SignatureEnvelope $envelope): string
    {
        return Token::hashFor(SignatureEnvelopeMother::tokenFor($envelope), self::SECRET);
    }

    /** @return list<EnvelopeEvidenceType> */
    private function evidenceTypes(SignatureEnvelope $envelope): array
    {
        return array_map(static fn($evidence): EnvelopeEvidenceType => $evidence->type(), $envelope->evidences());
    }
}
