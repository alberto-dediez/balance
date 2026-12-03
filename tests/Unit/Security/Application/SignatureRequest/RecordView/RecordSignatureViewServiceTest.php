<?php

declare(strict_types=1);

namespace App\Tests\Unit\Security\Application\SignatureRequest\RecordView;

use App\Security\Application\Impersonation\ImpersonationGuard;
use App\Security\Application\SignatureRequest\RecordView\RecordSignatureViewRequest;
use App\Security\Application\SignatureRequest\RecordView\RecordSignatureViewService;
use App\Security\Domain\Model\SignatureRequest\SignatureDocumentViewed;
use App\Security\Domain\Model\SignatureRequest\SignatureRequestRepository;
use App\Security\Domain\Model\SignatureRequest\SignatureRequestStatus;
use App\Security\Domain\Model\SignatureRequest\SignatureTokenInvalidException;
use App\Security\Domain\Model\SignatureRequest\SigningWhileImpersonatingException;
use App\Shared\Domain\Event\DomainEventPublisher;
use App\Tests\Unit\Security\Domain\Model\SignatureRequest\SignatureRequestMother;
use App\Tests\Unit\Security\Domain\Model\SignatureRequest\SignatureRequestRepositoryMother;
use App\Tests\Unit\Shared\Application\CurrentImpersonation\StubCurrentSessionImpersonationProvider;
use App\Tests\Unit\Shared\Domain\Event\SpyDomainEventSubscriber;
use PHPUnit\Framework\TestCase;

class RecordSignatureViewServiceTest extends TestCase
{
    private SpyDomainEventSubscriber $spy;

    protected function setUp(): void
    {
        DomainEventPublisher::instance()->reset();
        $this->spy = new SpyDomainEventSubscriber();
    }

    public function testRecordsViewAndTransitionsToViewState(): void
    {
        $repository = SignatureRequestRepositoryMother::inMemory();
        $signatureRequest = SignatureRequestMother::registeredSignatureRequest();
        $token = $signatureRequest->token();
        $repository->add($signatureRequest);

        $sut = $this->service($repository);

        $response = $sut(new RecordSignatureViewRequest(
            tokenPlainValue: $token->plainValue(),
            signerIp: '127.0.0.1',
            signerUserAgent: 'TestBrowser',
        ));

        $this->assertFalse($response->alreadySigned);
        $this->assertEquals(SignatureRequestStatus::Viewed, $response->signatureRequest->status());
        $this->assertInstanceOf(SignatureDocumentViewed::class, $this->spy->lastEvent());
    }

    public function testThrowsWhenTokenNotFound(): void
    {
        $this->expectException(SignatureTokenInvalidException::class);

        $repository = SignatureRequestRepositoryMother::inMemory();
        $sut = $this->service($repository);

        $sut(new RecordSignatureViewRequest(tokenPlainValue: 'invalid-token-value'));
    }

    public function testReturnsAlreadySignedWhenSigned(): void
    {
        $repository = SignatureRequestRepositoryMother::inMemory();
        $signatureRequest = SignatureRequestMother::registeredSignatureRequest();
        $token = $signatureRequest->token();

        $proof = \App\Security\Domain\Model\SignatureRequest\SignatureProof::create(
            signedAt: new \DateTimeImmutable(),
            documentHashAtSigning: 'h',
            signedDocumentSha256: 'h2',
            driver: 'hmac',
            proofPayload: 'p',
        );
        $signatureRequest->sign($proof, new \App\Security\Domain\Model\SignatureRequest\DocumentReference());

        $repository->add($signatureRequest);

        $sut = $this->service($repository);

        $response = $sut(new RecordSignatureViewRequest(tokenPlainValue: $token->plainValue()));

        $this->assertTrue($response->alreadySigned);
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
        $repository->add($signatureRequest);

        DomainEventPublisher::instance()->reset();
        $this->spy = new SpyDomainEventSubscriber();

        $sut = $this->service($repository, $sessionImpersonation);

        try {
            $sut(new RecordSignatureViewRequest(
                tokenPlainValue: $token->plainValue(),
                signerIp: '127.0.0.1',
                signerUserAgent: 'TestBrowser',
            ));
            $this->fail('SigningWhileImpersonatingException was not thrown');
        } catch (SigningWhileImpersonatingException) {
        }

        $this->assertSame([], $this->spy->events());
        $this->assertEquals(SignatureRequestStatus::Pending, $signatureRequest->status());
    }

    private function service(
        SignatureRequestRepository $repository,
        StubCurrentSessionImpersonationProvider $sessionImpersonation = new StubCurrentSessionImpersonationProvider(),
    ): RecordSignatureViewService {
        return new RecordSignatureViewService(
            repository: $repository,
            impersonationGuard: new ImpersonationGuard($sessionImpersonation),
            appSecret: 'test-app-secret',
        );
    }
}
