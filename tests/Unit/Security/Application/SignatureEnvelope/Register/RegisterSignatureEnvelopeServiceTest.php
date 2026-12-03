<?php

declare(strict_types=1);

namespace App\Tests\Unit\Security\Application\SignatureEnvelope\Register;

use App\Security\Application\Impersonation\ImpersonationGuard;
use App\Security\Application\SignatureEnvelope\Register\RegisterEnvelopeSignerRequest;
use App\Security\Application\SignatureEnvelope\Register\RegisterSignatureEnvelopeRequest;
use App\Security\Application\SignatureEnvelope\Register\RegisterSignatureEnvelopeService;
use App\Security\Application\SignatureEnvelope\SignatureEnvelopeAuthorizer;
use App\Security\Application\UnauthorizedActionException;
use App\Security\Domain\Model\Account\AccountId;
use App\Security\Domain\Model\SignatureEnvelope\InvalidSignersException;
use App\Security\Domain\Model\SignatureEnvelope\SignatureEnvelopeFilter;
use App\Security\Domain\Model\SignatureEnvelope\SignatureEnvelopeSignerNotified;
use App\Security\Domain\Model\SignatureEnvelope\SignatureEnvelopeStatus;
use App\Security\Domain\Model\SignatureRequest\NotificationChannel;
use App\Security\Domain\Model\SignatureRequest\SmsChannelNotEnabledException;
use App\Security\Infrastructure\Persistence\InMemory\Repository\InMemorySignatureEnvelopeRepository;
use App\Shared\Domain\Event\DomainEventPublisher;
use App\Tests\Unit\Security\Domain\Model\SignatureEnvelope\SignatureEnvelopeRepositoryMother;
use App\Tests\Unit\Security\Domain\Model\User\UserMother;
use App\Tests\Unit\Shared\Application\CurrentImpersonation\StubCurrentSessionImpersonationProvider;
use App\Tests\Unit\Shared\Domain\Event\SpyDomainEventSubscriber;
use PHPUnit\Framework\TestCase;

class RegisterSignatureEnvelopeServiceTest extends TestCase
{
    private SpyDomainEventSubscriber $spy;
    private InMemorySignatureEnvelopeRepository $repository;
    private string $documentPath;

    protected function setUp(): void
    {
        DomainEventPublisher::instance()->reset();
        $this->spy = new SpyDomainEventSubscriber();
        $this->repository = SignatureEnvelopeRepositoryMother::inMemory();
        $this->documentPath = sys_get_temp_dir() . '/envelope_register_' . uniqid() . '.pdf';
        file_put_contents($this->documentPath, '%PDF-1.4 test');
    }

    protected function tearDown(): void
    {
        @unlink($this->documentPath);
    }

    public function testRegistersWithOneSigner(): void
    {
        $response = $this->createSUT()($this->request([$this->signer('ana@example.com')]), UserMother::adminUser());

        $envelope = $this->repository->find($response->signatureEnvelopeId);

        $this->assertNotNull($envelope);
        $this->assertSame(SignatureEnvelopeStatus::Pending, $response->status);
        $this->assertNotEmpty($response->tokenPlainValue);
        $this->assertSame(1, $envelope->signersCount());
        $this->assertSame(hash_file('sha256', $this->documentPath), $envelope->documentToSign()->sha256());
        $this->assertInstanceOf(SignatureEnvelopeSignerNotified::class, $this->spy->lastEvent());
    }

    public function testRegistersWithSeveralSigners(): void
    {
        $user = UserMother::adminUser();

        $response = $this->createSUT()($this->request([
            $this->signer('ana@example.com'),
            $this->signer('luis@example.com'),
            $this->signer('eva@example.com'),
        ]), $user);

        $envelope = $this->repository->find($response->signatureEnvelopeId);

        $this->assertNotNull($envelope);
        $this->assertSame(3, $envelope->signersCount());
        $this->assertEquals($user->id(), $envelope->requestedBy());
        $this->assertSame(['ana@example.com', 'luis@example.com', 'eva@example.com'], array_map(static fn($signer): ?string => $signer->signer()->email(), $envelope->signers()));
    }

    public function testSmsChannelDisabledThrows(): void
    {
        $this->expectException(SmsChannelNotEnabledException::class);

        $this->createSUT()($this->request([
            new RegisterEnvelopeSignerRequest(name: 'Ana', notificationChannel: NotificationChannel::Sms, phone: '+34600000000'),
        ]), UserMother::adminUser());
    }

    public function testEmptySignersThrows(): void
    {
        $this->expectException(InvalidSignersException::class);

        $this->createSUT()($this->request([]), UserMother::adminUser());
    }

    public function testUnauthorizedUserThrows(): void
    {
        $this->expectException(UnauthorizedActionException::class);

        $this->createSUT()($this->request([$this->signer('ana@example.com')]), UserMother::registeredUser());
    }

    public function testDeniedWhileImpersonatingUser(): void
    {
        $sut = $this->createSUT(new StubCurrentSessionImpersonationProvider(impersonatingUser: true));

        try {
            $sut($this->request([$this->signer('ana@example.com')]), UserMother::adminUser());
            $this->fail('UnauthorizedActionException was not thrown');
        } catch (UnauthorizedActionException) {
        }

        $this->assertSame([], $this->spy->events());
        $this->assertSame(0, $this->repository->totalResultsByFilter(new SignatureEnvelopeFilter()));
    }

    public function testAllowedWhileImpersonatingAccount(): void
    {
        $sut = $this->createSUT(new StubCurrentSessionImpersonationProvider(accountImpersonation: true));

        $response = $sut($this->request([$this->signer('ana@example.com')]), UserMother::adminUser());

        $this->assertNotNull($this->repository->find($response->signatureEnvelopeId));
        $this->assertSame(SignatureEnvelopeStatus::Pending, $response->status);
        $this->assertNotEmpty($response->tokenPlainValue);
        $this->assertInstanceOf(SignatureEnvelopeSignerNotified::class, $this->spy->lastEvent());
    }

    public function testIsHandled(): void
    {
        $this->assertTrue($this->createSUT()->isHandled(new RegisterSignatureEnvelopeRequest()));
    }

    /** @param list<RegisterEnvelopeSignerRequest> $signers */
    private function request(array $signers): RegisterSignatureEnvelopeRequest
    {
        return new RegisterSignatureEnvelopeRequest(
            documentToSignPath: $this->documentPath,
            signers: $signers,
            accountId: new AccountId('account-id-test'),
        );
    }

    private function signer(string $email): RegisterEnvelopeSignerRequest
    {
        return new RegisterEnvelopeSignerRequest(name: 'Signer ' . $email, email: $email);
    }

    private function createSUT(
        StubCurrentSessionImpersonationProvider $sessionImpersonation = new StubCurrentSessionImpersonationProvider(),
    ): RegisterSignatureEnvelopeService {
        return new RegisterSignatureEnvelopeService($this->repository, new SignatureEnvelopeAuthorizer(), new ImpersonationGuard($sessionImpersonation), 'test-app-secret');
    }
}
