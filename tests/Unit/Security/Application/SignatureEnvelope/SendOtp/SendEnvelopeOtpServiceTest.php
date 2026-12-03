<?php

declare(strict_types=1);

namespace App\Tests\Unit\Security\Application\SignatureEnvelope\SendOtp;

use App\Security\Application\Impersonation\ImpersonationGuard;
use App\Security\Application\Signature\OtpChannelResolver;
use App\Security\Application\SignatureEnvelope\SendOtp\SendEnvelopeOtpRequest;
use App\Security\Application\SignatureEnvelope\SendOtp\SendEnvelopeOtpResponse;
use App\Security\Application\SignatureEnvelope\SendOtp\SendEnvelopeOtpService;
use App\Security\Domain\Model\SignatureEnvelope\SignatureEnvelope;
use App\Security\Domain\Model\SignatureEnvelope\SignatureEnvelopeId;
use App\Security\Domain\Model\SignatureEnvelope\SignatureEnvelopeOtpRequested;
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

class SendEnvelopeOtpServiceTest extends TestCase
{
    private InMemorySignatureEnvelopeRepository $repository;
    private SpyDomainEventSubscriber $spy;

    protected function setUp(): void
    {
        DomainEventPublisher::instance()->reset();
        $this->spy = new SpyDomainEventSubscriber();
        $this->repository = SignatureEnvelopeRepositoryMother::inMemory();
    }

    public function testSendsACodeToTheCurrentSigner(): void
    {
        $envelope = $this->add(SignatureEnvelopeMother::registered(2));

        $response = $this->send(SignatureEnvelopeMother::tokenFor($envelope));

        $this->assertFalse($response->alreadyVerified);
        $this->assertSame(NotificationChannel::Email, $response->notificationChannel);
        $this->assertSame('s******@example.com', $response->maskedDestination);
        $this->assertInstanceOf(SignatureEnvelopeOtpRequested::class, $this->spy->lastEvent());
        $this->assertNotNull($envelope->signerAt(1)?->otpChallenge()?->codeHash());
    }

    public function testDoesNotRegenerateAValidCode(): void
    {
        $envelope = $this->add(SignatureEnvelopeMother::registered(1));
        $token = SignatureEnvelopeMother::tokenFor($envelope);

        $this->send($token);
        $codeHash = $envelope->signerAt(1)?->otpChallenge()?->codeHash();
        $events = count($this->spy->events());

        $this->send($token);

        $this->assertSame($codeHash, $envelope->signerAt(1)?->otpChallenge()?->codeHash());
        $this->assertCount($events, $this->spy->events());
    }

    public function testAVerifiedCodeDoesNotVerifyANewSession(): void
    {
        $envelope = $this->add(SignatureEnvelopeMother::registered(1));
        $token = SignatureEnvelopeMother::tokenFor($envelope);
        $challenge = OtpChallenge::generate(SignatureEnvelopeMother::APP_SECRET);
        $tokenHash = Token::hashFor($token, SignatureEnvelopeMother::APP_SECRET);
        $envelope->sendOtp($tokenHash, $challenge, NotificationChannel::Email, SignatureEnvelopeMother::context());
        $envelope->verifyOtp($tokenHash, $challenge->plainCode(), SignatureEnvelopeMother::APP_SECRET, SignatureEnvelopeMother::context());
        $verifiedCodeHash = $envelope->signerAt(1)?->otpChallenge()?->codeHash();

        $response = $this->send($token);

        $this->assertFalse($response->alreadyVerified);
        $this->assertInstanceOf(SignatureEnvelopeOtpRequested::class, $this->spy->lastEvent());
        $this->assertNotSame($verifiedCodeHash, $envelope->signerAt(1)?->otpChallenge()?->codeHash());
        $this->assertFalse($envelope->signerAt(1)?->isOtpVerified());
    }

    public function testWithoutRequiredCodeIsAlreadyVerified(): void
    {
        $envelope = $this->add(SignatureEnvelopeMother::from(id: (string) SignatureEnvelopeId::generate(), otpRequired: false));

        $this->assertTrue($this->send(SignatureEnvelopeMother::tokenFor($envelope))->alreadyVerified);
    }

    public function testSignerWhoAlreadySignedIsAlreadyVerified(): void
    {
        $envelope = $this->add(SignatureEnvelopeMother::registered(2));
        $firstToken = SignatureEnvelopeMother::tokenFor($envelope);
        SignatureEnvelopeMother::signCurrent($envelope);

        $this->assertTrue($this->send($firstToken)->alreadyVerified);
    }

    public function testUsesSmsWhenTheSignerChannelIsSms(): void
    {
        $envelope = $this->add(SignatureEnvelopeMother::from(id: (string) SignatureEnvelopeId::generate(), channel: NotificationChannel::Sms));

        $response = $this->send(SignatureEnvelopeMother::tokenFor($envelope), smsEnabled: true);

        $this->assertSame(NotificationChannel::Sms, $response->notificationChannel);
        $this->assertSame('*********001', $response->maskedDestination);
    }

    public function testUnknownTokenThrows(): void
    {
        $this->expectException(SignatureTokenInvalidException::class);

        $this->send('unknown-token');
    }

    public function testExpiredByDateThrows(): void
    {
        $envelope = $this->add(SignatureEnvelopeMother::registered(1));
        (new \ReflectionProperty(SignatureEnvelope::class, 'expiresAt'))->setValue($envelope, new \DateTimeImmutable('-1 day'));

        $this->expectException(SignatureTokenInvalidException::class);

        $this->send(SignatureEnvelopeMother::tokenFor($envelope));
    }

    public function testCancelledThrows(): void
    {
        $envelope = $this->add(SignatureEnvelopeMother::registered(1));
        $envelope->cancel(UserId::generate());

        $this->expectException(SignatureTokenInvalidException::class);

        $this->send(SignatureEnvelopeMother::tokenFor($envelope));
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
        $envelope = $this->add(SignatureEnvelopeMother::registered(2));
        $events = count($this->spy->events());

        try {
            $this->send(SignatureEnvelopeMother::tokenFor($envelope), sessionImpersonation: $sessionImpersonation);
            $this->fail('SigningWhileImpersonatingException was not thrown');
        } catch (SigningWhileImpersonatingException) {
        }

        $this->assertCount($events, $this->spy->events());
        $this->assertNull($envelope->signerAt(1)?->otpChallenge());
    }

    private function send(
        string $token,
        bool $smsEnabled = false,
        StubCurrentSessionImpersonationProvider $sessionImpersonation = new StubCurrentSessionImpersonationProvider(),
    ): SendEnvelopeOtpResponse {
        return (new SendEnvelopeOtpService($this->repository, new OtpChannelResolver($smsEnabled), new ImpersonationGuard($sessionImpersonation), SignatureEnvelopeMother::APP_SECRET))(
            new SendEnvelopeOtpRequest($token, SignatureEnvelopeMother::context()),
        );
    }

    private function add(SignatureEnvelope $envelope): SignatureEnvelope
    {
        $this->repository->add($envelope);

        return $envelope;
    }
}
