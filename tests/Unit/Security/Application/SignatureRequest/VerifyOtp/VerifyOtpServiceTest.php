<?php

declare(strict_types=1);

namespace App\Tests\Unit\Security\Application\SignatureRequest\VerifyOtp;

use App\Security\Application\Impersonation\ImpersonationGuard;
use App\Security\Application\Signature\OtpChannelResolver;
use App\Security\Application\SignatureRequest\VerifyOtp\VerifyOtpRequest;
use App\Security\Application\SignatureRequest\VerifyOtp\VerifyOtpResponse;
use App\Security\Application\SignatureRequest\VerifyOtp\VerifyOtpService;
use App\Security\Domain\Model\SignatureRequest\NotificationChannel;
use App\Security\Domain\Model\SignatureRequest\OtpChallenge;
use App\Security\Domain\Model\SignatureRequest\SignatureOtpVerified;
use App\Security\Domain\Model\SignatureRequest\SignatureRequestId;
use App\Security\Domain\Model\SignatureRequest\SignatureTokenInvalidException;
use App\Security\Domain\Model\SignatureRequest\SigningWhileImpersonatingException;
use App\Shared\Domain\Event\DomainEventPublisher;
use App\Tests\Unit\Security\Domain\Model\SignatureRequest\SignatureRequestMother;
use App\Tests\Unit\Security\Domain\Model\SignatureRequest\SignatureRequestRepositoryMother;
use App\Tests\Unit\Shared\Application\CurrentImpersonation\StubCurrentSessionImpersonationProvider;
use App\Tests\Unit\Shared\Domain\Event\SpyDomainEventSubscriber;
use PHPUnit\Framework\TestCase;

class VerifyOtpServiceTest extends TestCase
{
    private const APP_SECRET = 'test-app-secret';

    private SpyDomainEventSubscriber $spy;

    protected function setUp(): void
    {
        DomainEventPublisher::instance()->reset();
        $this->spy = new SpyDomainEventSubscriber();
    }

    public function testVerifiesCorrectCodeAndPublishesEvent(): void
    {
        $repository = SignatureRequestRepositoryMother::inMemory();
        $signatureRequest = SignatureRequestMother::registeredSignatureRequest();
        $token = $signatureRequest->token();

        $challenge = OtpChallenge::generate(self::APP_SECRET);
        $signatureRequest->sendOtp($challenge);
        $repository->add($signatureRequest);

        $sut = new VerifyOtpService(repository: $repository, channelResolver: new OtpChannelResolver(), impersonationGuard: new ImpersonationGuard(new StubCurrentSessionImpersonationProvider()), appSecret: self::APP_SECRET);

        $response = $sut(new VerifyOtpRequest(
            tokenPlainValue: $token->plainValue(),
            otpCode: $challenge->plainCode(),
            signerIp: '192.168.1.1',
        ));

        $this->assertTrue($response->verified);
        $this->assertFalse($response->locked);
        $this->assertEquals(3, $response->attemptsLeft);

        $verifiedEvent = null;
        foreach (array_reverse($this->spy->events()) as $event) {
            if ($event instanceof SignatureOtpVerified) {
                $verifiedEvent = $event;
                break;
            }
        }
        $this->assertNotNull($verifiedEvent);
        $this->assertEquals('192.168.1.1', $verifiedEvent->signerIp());

        $updated = $repository->findByToken($signatureRequest->token()->hash());
        $this->assertTrue($updated?->isOtpVerified() ?? false);
    }

    public function testRejectsWrongCodeAndDecrementsAttempts(): void
    {
        $repository = SignatureRequestRepositoryMother::inMemory();
        $signatureRequest = SignatureRequestMother::registeredSignatureRequest();
        $token = $signatureRequest->token();

        $challenge = OtpChallenge::generate(self::APP_SECRET);
        $signatureRequest->sendOtp($challenge);
        $repository->add($signatureRequest);

        $sut = new VerifyOtpService(repository: $repository, channelResolver: new OtpChannelResolver(), impersonationGuard: new ImpersonationGuard(new StubCurrentSessionImpersonationProvider()), appSecret: self::APP_SECRET);

        $wrongCode = '111111' === $challenge->plainCode() ? '222222' : '111111';
        $response = $sut(new VerifyOtpRequest(
            tokenPlainValue: $token->plainValue(),
            otpCode: $wrongCode,
        ));

        $this->assertFalse($response->verified);
        $this->assertFalse($response->locked);
        $this->assertEquals(2, $response->attemptsLeft);

        $updated = $repository->findByToken($signatureRequest->token()->hash());
        $this->assertEquals(1, $updated?->otpChallenge()?->attempts());
    }

    public function testLocksAfterThreeWrongAttempts(): void
    {
        $repository = SignatureRequestRepositoryMother::inMemory();
        $signatureRequest = SignatureRequestMother::registeredSignatureRequest();
        $token = $signatureRequest->token();

        $challenge = OtpChallenge::generate(self::APP_SECRET);
        $signatureRequest->sendOtp($challenge);
        $repository->add($signatureRequest);

        $sut = new VerifyOtpService(repository: $repository, channelResolver: new OtpChannelResolver(), impersonationGuard: new ImpersonationGuard(new StubCurrentSessionImpersonationProvider()), appSecret: self::APP_SECRET);
        $wrongCode = '111111' === $challenge->plainCode() ? '222222' : '111111';

        $sut(new VerifyOtpRequest(tokenPlainValue: $token->plainValue(), otpCode: $wrongCode));
        $sut(new VerifyOtpRequest(tokenPlainValue: $token->plainValue(), otpCode: $wrongCode));
        $response = $sut(new VerifyOtpRequest(tokenPlainValue: $token->plainValue(), otpCode: $wrongCode));

        $this->assertFalse($response->verified);
        $this->assertTrue($response->locked);
        $this->assertEquals(0, $response->attemptsLeft);
    }

    public function testThrowsSignatureTokenInvalidExceptionForUnknownToken(): void
    {
        $this->expectException(SignatureTokenInvalidException::class);

        $repository = SignatureRequestRepositoryMother::inMemory();
        $sut = new VerifyOtpService(repository: $repository, channelResolver: new OtpChannelResolver(), impersonationGuard: new ImpersonationGuard(new StubCurrentSessionImpersonationProvider()), appSecret: self::APP_SECRET);

        $sut(new VerifyOtpRequest(tokenPlainValue: 'nonexistent-token', otpCode: '123456'));
    }

    public function testThrowsSignatureTokenInvalidExceptionForExpiredRequest(): void
    {
        $this->expectException(SignatureTokenInvalidException::class);

        $repository = SignatureRequestRepositoryMother::inMemory();
        $signatureRequest = SignatureRequestMother::registeredSignatureRequest();
        $signatureRequest->expire();
        $token = $signatureRequest->token();
        $repository->add($signatureRequest);

        $sut = new VerifyOtpService(repository: $repository, channelResolver: new OtpChannelResolver(), impersonationGuard: new ImpersonationGuard(new StubCurrentSessionImpersonationProvider()), appSecret: self::APP_SECRET);
        $sut(new VerifyOtpRequest(tokenPlainValue: $token->plainValue(), otpCode: '123456'));
    }

    public function testResponseIncludesNotificationChannelAndMaskedDestination(): void
    {
        $repository = SignatureRequestRepositoryMother::inMemory();
        $signatureRequest = SignatureRequestMother::from(
            id: '00000000-0000-0000-0000-000000000099',
            signerEmail: 'signer@example.com',
        );
        $token = $signatureRequest->token();

        $challenge = OtpChallenge::generate(self::APP_SECRET);
        $signatureRequest->sendOtp($challenge);
        $repository->add($signatureRequest);

        $sut = new VerifyOtpService(repository: $repository, channelResolver: new OtpChannelResolver(), impersonationGuard: new ImpersonationGuard(new StubCurrentSessionImpersonationProvider()), appSecret: self::APP_SECRET);
        $wrongCode = '111111' === $challenge->plainCode() ? '222222' : '111111';
        $response = $sut(new VerifyOtpRequest(tokenPlainValue: $token->plainValue(), otpCode: $wrongCode));

        $this->assertNotEmpty($response->maskedDestination);
        $this->assertStringContainsString('@example.com', $response->maskedDestination);
    }

    public function testRespondsWithTheSmsChannelUsedToSendTheCode(): void
    {
        $response = $this->verifyWrongCodeOfASignerWithPhone(new OtpChannelResolver(smsEnabled: true));

        $this->assertSame(NotificationChannel::Sms, $response->notificationChannel);
        $this->assertSame('*********789', $response->maskedDestination);
    }

    public function testRespondsWithTheWhatsappChannelUsedToSendTheCode(): void
    {
        $response = $this->verifyWrongCodeOfASignerWithPhone(new OtpChannelResolver(whatsappEnabled: true));

        $this->assertSame(NotificationChannel::Whatsapp, $response->notificationChannel);
        $this->assertSame('*********789', $response->maskedDestination);
    }

    public function testRespondsWithTheEmailChannelWhenNoPhoneChannelIsEnabled(): void
    {
        $response = $this->verifyWrongCodeOfASignerWithPhone(new OtpChannelResolver());

        $this->assertSame(NotificationChannel::Email, $response->notificationChannel);
        $this->assertSame('s*****@example.com', $response->maskedDestination);
    }

    private function verifyWrongCodeOfASignerWithPhone(OtpChannelResolver $channelResolver): VerifyOtpResponse
    {
        $repository = SignatureRequestRepositoryMother::inMemory();
        $signatureRequest = SignatureRequestMother::from(
            id: (string) SignatureRequestId::generate(),
            signerEmail: 'signer@example.com',
            signerPhone: '+34123456789',
        );
        $token = $signatureRequest->token();

        $challenge = OtpChallenge::generate(self::APP_SECRET);
        $signatureRequest->sendOtp($challenge);
        $repository->add($signatureRequest);

        $sut = new VerifyOtpService(repository: $repository, channelResolver: $channelResolver, impersonationGuard: new ImpersonationGuard(new StubCurrentSessionImpersonationProvider()), appSecret: self::APP_SECRET);
        $wrongCode = '111111' === $challenge->plainCode() ? '222222' : '111111';

        return $sut(new VerifyOtpRequest(tokenPlainValue: $token->plainValue(), otpCode: $wrongCode));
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
        $repository = SignatureRequestRepositoryMother::inMemory();
        $signatureRequest = SignatureRequestMother::registeredSignatureRequest();
        $token = $signatureRequest->token();

        $challenge = OtpChallenge::generate(self::APP_SECRET);
        $signatureRequest->sendOtp($challenge);
        $repository->add($signatureRequest);

        DomainEventPublisher::instance()->reset();
        $this->spy = new SpyDomainEventSubscriber();

        $sut = new VerifyOtpService(
            repository: $repository,
            channelResolver: new OtpChannelResolver(),
            impersonationGuard: new ImpersonationGuard($sessionImpersonation),
            appSecret: self::APP_SECRET,
        );

        try {
            $sut(new VerifyOtpRequest(tokenPlainValue: $token->plainValue(), otpCode: $challenge->plainCode(), signerIp: '192.168.1.1'));
            $this->fail('SigningWhileImpersonatingException was not thrown');
        } catch (SigningWhileImpersonatingException) {
        }

        $this->assertSame([], $this->spy->events());
        $this->assertFalse($signatureRequest->isOtpVerified());
        $this->assertSame(0, $signatureRequest->otpChallenge()?->attempts());
    }
}
