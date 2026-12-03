<?php

declare(strict_types=1);

namespace App\Tests\Unit\Security\Application\SignatureRequest\Register;

use App\Security\Application\Impersonation\ImpersonationGuard;
use App\Security\Application\SignatureRequest\Register\RegisterSignatureRequestRequest;
use App\Security\Application\SignatureRequest\Register\RegisterSignatureRequestService;
use App\Security\Application\SignatureRequest\SignatureRequestAuthorizer;
use App\Security\Application\UnauthorizedActionException;
use App\Security\Domain\Model\Account\AccountId;
use App\Security\Domain\Model\SignatureRequest\SignatureRequestFilter;
use App\Security\Domain\Model\SignatureRequest\SignatureRequestRegistered;
use App\Security\Domain\Model\SignatureRequest\SignatureRequestRepository;
use App\Shared\Domain\Event\DomainEventPublisher;
use App\Shared\Domain\Model\Locale\Locale;
use App\Tests\Unit\Security\Domain\Model\SignatureRequest\SignatureRequestRepositoryMother;
use App\Tests\Unit\Security\Domain\Model\User\UserMother;
use App\Tests\Unit\Shared\Application\CurrentImpersonation\StubCurrentSessionImpersonationProvider;
use App\Tests\Unit\Shared\Domain\Event\SpyDomainEventSubscriber;
use PHPUnit\Framework\TestCase;

class RegisterSignatureRequestServiceTest extends TestCase
{
    private SpyDomainEventSubscriber $spySubscriber;

    protected function setUp(): void
    {
        DomainEventPublisher::instance()->reset();

        $this->spySubscriber = new SpyDomainEventSubscriber();
    }

    public function testUseCase(): void
    {
        $repository = SignatureRequestRepositoryMother::inMemory();

        $sut = $this->createSUT($repository);

        $request = new RegisterSignatureRequestRequest(
            documentToSignPath: '/tmp/test.pdf',
            signerName: 'Test Signer',
            signerLocale: Locale::Spanish,
            signerEmail: 'signer@example.com',
            signerPhone: null,
            accountId: new AccountId('account-id-test'),
        );

        // DocumentReference::fromPath checks file readability - use an existing path
        touch('/tmp/test.pdf');

        $result = $sut($request, UserMother::adminUser());

        $this->assertNotEmpty((string) $result->signatureRequestId);
        $this->assertEquals(36, strlen((string) $result->signatureRequestId));
        $this->assertNotEmpty($result->tokenPlainValue);

        $persisted = $repository->find($result->signatureRequestId);

        $this->assertNotNull($persisted);

        $lastEvent = $this->spySubscriber->lastEvent();

        $this->assertNotNull($lastEvent);
        $this->assertInstanceOf(SignatureRequestRegistered::class, $lastEvent);
        $this->assertEquals('Test Signer', $lastEvent->signer()->name());
        $this->assertTrue($persisted->id()->equals($lastEvent->signatureRequestId()));

        $payload = $lastEvent->payload();
        $this->assertArrayHasKey('tokenHash', $payload);
        $this->assertArrayNotHasKey('tokenPlainValue', $payload);
    }

    public function testDeniedWhileImpersonatingUser(): void
    {
        $repository = SignatureRequestRepositoryMother::inMemory();
        touch('/tmp/test.pdf');

        $sut = $this->createSUT($repository, new StubCurrentSessionImpersonationProvider(impersonatingUser: true));

        try {
            $sut($this->request(), UserMother::adminUser());
            $this->fail('UnauthorizedActionException was not thrown');
        } catch (UnauthorizedActionException) {
        }

        $this->assertSame([], $this->spySubscriber->events());
        $this->assertSame(0, $repository->totalResultsByFilter(new SignatureRequestFilter()));
    }

    public function testAllowedWhileImpersonatingAccount(): void
    {
        $repository = SignatureRequestRepositoryMother::inMemory();
        touch('/tmp/test.pdf');

        $sut = $this->createSUT($repository, new StubCurrentSessionImpersonationProvider(accountImpersonation: true));

        $result = $sut($this->request(), UserMother::adminUser());

        $this->assertNotNull($repository->find($result->signatureRequestId));
        $this->assertNotEmpty($result->tokenPlainValue);
        $this->assertInstanceOf(SignatureRequestRegistered::class, $this->spySubscriber->lastEvent());
    }

    public function testIsHandle(): void
    {
        $repository = SignatureRequestRepositoryMother::inMemory();

        $sut = $this->createSUT($repository);

        $result = $sut->isHandled(new RegisterSignatureRequestRequest());

        $this->assertTrue($result);
    }

    private function request(): RegisterSignatureRequestRequest
    {
        return new RegisterSignatureRequestRequest(
            documentToSignPath: '/tmp/test.pdf',
            signerName: 'Test Signer',
            signerLocale: Locale::Spanish,
            signerEmail: 'signer@example.com',
            signerPhone: null,
            accountId: new AccountId('account-id-test'),
        );
    }

    private function createSUT(
        SignatureRequestRepository $repository,
        StubCurrentSessionImpersonationProvider $sessionImpersonation = new StubCurrentSessionImpersonationProvider(),
    ): RegisterSignatureRequestService {
        return new RegisterSignatureRequestService(
            signatureRequestRepository: $repository,
            authorizer: new SignatureRequestAuthorizer(),
            impersonationGuard: new ImpersonationGuard($sessionImpersonation),
            appSecret: 'test-app-secret',
        );
    }
}
