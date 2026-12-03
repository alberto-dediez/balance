<?php

declare(strict_types=1);

namespace App\Tests\Unit\Security\Application\SignatureEnvelope\VerifyOtp;

use App\Security\Application\Impersonation\ImpersonationGuard;
use App\Security\Application\Signature\OtpChannelResolver;
use App\Security\Application\SignatureEnvelope\VerifyOtp\VerifyEnvelopeOtpRequest;
use App\Security\Application\SignatureEnvelope\VerifyOtp\VerifyEnvelopeOtpResponse;
use App\Security\Application\SignatureEnvelope\VerifyOtp\VerifyEnvelopeOtpService;
use App\Security\Domain\Model\SignatureEnvelope\SignatureEnvelope;
use App\Security\Domain\Model\SignatureRequest\NotificationChannel;
use App\Security\Domain\Model\SignatureRequest\OtpChallenge;
use App\Security\Domain\Model\SignatureRequest\SignatureTokenInvalidException;
use App\Security\Domain\Model\SignatureRequest\SigningWhileImpersonatingException;
use App\Security\Domain\Model\SignatureRequest\Token;
use App\Security\Domain\Model\User\UserId;
use App\Security\Infrastructure\Persistence\InMemory\Repository\InMemorySignatureEnvelopeRepository;
use App\Shared\Domain\Event\DomainEventPublisher;
use App\Tests\Unit\Security\Domain\Model\SignatureEnvelope\SignatureEnvelopeMother;
use App\Tests\Unit\Security\Domain\Model\SignatureEnvelope\SignatureEnvelopeRepositoryMother;
use App\Tests\Unit\Shared\Application\CurrentImpersonation\StubCurrentSessionImpersonationProvider;
use App\Tests\Unit\Shared\Domain\Event\SpyDomainEventSubscriber;
use PHPUnit\Framework\TestCase;

class VerifyEnvelopeOtpServiceTest extends TestCase
{
    private const string SECRET = SignatureEnvelopeMother::APP_SECRET;

    private InMemorySignatureEnvelopeRepository $repository;

    protected function setUp(): void
    {
        DomainEventPublisher::instance()->reset();
        $this->repository = SignatureEnvelopeRepositoryMother::inMemory();
    }

    public function testRightCodeIsVerified(): void
    {
        [$envelope, $code] = $this->envelopeWithCode();

        $response = $this->verify(SignatureEnvelopeMother::tokenFor($envelope), $code);

        $this->assertTrue($response->verified);
        $this->assertFalse($response->locked);
        $this->assertTrue($envelope->signerAt(1)?->isOtpVerified());
    }

    public function testWrongCodeIsRejected(): void
    {
        [$envelope] = $this->envelopeWithCode();

        $response = $this->verify(SignatureEnvelopeMother::tokenFor($envelope), '000000');

        $this->assertFalse($response->verified);
        $this->assertSame(2, $response->attemptsLeft);
        $this->assertSame('s******@example.com', $response->maskedDestination);
    }

    public function testLockedAfterThreeFailures(): void
    {
        [$envelope, $code] = $this->envelopeWithCode();
        $token = SignatureEnvelopeMother::tokenFor($envelope);

        $this->verify($token, '000000');
        $this->verify($token, '000000');
        $response = $this->verify($token, '000000');

        $this->assertTrue($response->locked);
        $this->assertSame(0, $response->attemptsLeft);
        $this->assertFalse($this->verify($token, $code)->verified);
    }

    public function testUnknownTokenThrows(): void
    {
        $this->expectException(SignatureTokenInvalidException::class);

        $this->verify('unknown-token', '123456');
    }

    public function testSignerWhoAlreadySignedThrows(): void
    {
        $envelope = $this->add(SignatureEnvelopeMother::registered(2));
        $firstToken = SignatureEnvelopeMother::tokenFor($envelope);
        SignatureEnvelopeMother::signCurrent($envelope);

        $this->expectException(SignatureTokenInvalidException::class);

        $this->verify($firstToken, '123456');
    }

    public function testCancelledThrows(): void
    {
        [$envelope, $code] = $this->envelopeWithCode();
        $envelope->cancel(UserId::generate());

        $this->expectException(SignatureTokenInvalidException::class);

        $this->verify(SignatureEnvelopeMother::tokenFor($envelope), $code);
    }

    public function testAWrongCodeReportsTheEffectiveSmsChannel(): void
    {
        [$envelope] = $this->envelopeWithCode();

        $response = $this->verify(SignatureEnvelopeMother::tokenFor($envelope), '000000', smsEnabled: true);

        $this->assertFalse($response->verified);
        $this->assertSame(NotificationChannel::Sms, $response->notificationChannel);
        $this->assertSame('*********001', $response->maskedDestination);
    }

    public function testAWrongCodeReportsTheEffectiveWhatsappChannel(): void
    {
        [$envelope] = $this->envelopeWithCode();

        $response = $this->verify(SignatureEnvelopeMother::tokenFor($envelope), '000000', whatsappEnabled: true);

        $this->assertSame(NotificationChannel::Whatsapp, $response->notificationChannel);
        $this->assertSame('*********001', $response->maskedDestination);
    }

    public function testAWrongCodeReportsTheEmailWhenNoPhoneChannelIsEnabled(): void
    {
        [$envelope] = $this->envelopeWithCode();

        $response = $this->verify(SignatureEnvelopeMother::tokenFor($envelope), '000000');

        $this->assertSame(NotificationChannel::Email, $response->notificationChannel);
        $this->assertSame('s******@example.com', $response->maskedDestination);
    }

    public function testExpiredByDateThrows(): void
    {
        [$envelope, $code] = $this->envelopeWithCode();
        (new \ReflectionProperty(SignatureEnvelope::class, 'expiresAt'))->setValue($envelope, new \DateTimeImmutable('-1 day'));

        $this->expectException(SignatureTokenInvalidException::class);

        $this->verify(SignatureEnvelopeMother::tokenFor($envelope), $code);
    }

    public function testThrowsWhenImpersonatingUser(): void
    {
        $this->assertDeniedWhileImpersonating(new StubCurrentSessionImpersonationProvider(impersonatingUser: true));
    }

    public function testThrowsWhenImpersonatingAccount(): void
    {
        $this->assertDeniedWhileImpersonating(new StubCurrentSessionImpersonationProvider(accountImpersonation: true));
    }

    private function assertDeniedWhileImpersonating(StubCurrentSessionImpersonationProvider $sessionImpersonation): void
    {
        [$envelope, $code] = $this->envelopeWithCode();
        $spy = new SpyDomainEventSubscriber();

        try {
            $this->verify(SignatureEnvelopeMother::tokenFor($envelope), $code, sessionImpersonation: $sessionImpersonation);
            $this->fail('SigningWhileImpersonatingException was not thrown');
        } catch (SigningWhileImpersonatingException) {
        }

        $this->assertSame([], $spy->events());
        $this->assertFalse($envelope->signerAt(1)?->isOtpVerified());
        $this->assertSame(0, $envelope->signerAt(1)->otpChallenge()?->attempts());
    }

    /** @return array{SignatureEnvelope, string} */
    private function envelopeWithCode(): array
    {
        $envelope = $this->add(SignatureEnvelopeMother::registered(1));
        $challenge = OtpChallenge::generate(self::SECRET);
        $envelope->sendOtp(Token::hashFor(SignatureEnvelopeMother::tokenFor($envelope), self::SECRET), $challenge, NotificationChannel::Email, SignatureEnvelopeMother::context());

        return [$envelope, $challenge->plainCode()];
    }

    private function verify(
        string $token,
        string $code,
        bool $smsEnabled = false,
        bool $whatsappEnabled = false,
        StubCurrentSessionImpersonationProvider $sessionImpersonation = new StubCurrentSessionImpersonationProvider(),
    ): VerifyEnvelopeOtpResponse {
        return (new VerifyEnvelopeOtpService($this->repository, new OtpChannelResolver($smsEnabled, $whatsappEnabled), new ImpersonationGuard($sessionImpersonation), self::SECRET))(
            new VerifyEnvelopeOtpRequest($token, $code, SignatureEnvelopeMother::context()),
        );
    }

    private function add(SignatureEnvelope $envelope): SignatureEnvelope
    {
        $this->repository->add($envelope);

        return $envelope;
    }
}
