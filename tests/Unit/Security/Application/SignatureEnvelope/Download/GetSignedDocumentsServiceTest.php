<?php

declare(strict_types=1);

namespace App\Tests\Unit\Security\Application\SignatureEnvelope\Download;

use App\Security\Application\SignatureEnvelope\Download\GetSignedDocumentsRequest;
use App\Security\Application\SignatureEnvelope\Download\GetSignedDocumentsService;
use App\Security\Domain\Model\SignatureRequest\SignatureTokenInvalidException;
use App\Security\Infrastructure\Persistence\InMemory\Repository\InMemorySignatureEnvelopeRepository;
use App\Shared\Domain\Event\DomainEventPublisher;
use App\Tests\Unit\Security\Domain\Model\SignatureEnvelope\SignatureEnvelopeMother;
use App\Tests\Unit\Security\Domain\Model\SignatureEnvelope\SignatureEnvelopeRepositoryMother;
use PHPUnit\Framework\TestCase;

class GetSignedDocumentsServiceTest extends TestCase
{
    private InMemorySignatureEnvelopeRepository $repository;

    protected function setUp(): void
    {
        DomainEventPublisher::instance()->reset();
        $this->repository = SignatureEnvelopeRepositoryMother::inMemory();
    }

    public function testValidDownloadTokenOfACompletedEnvelope(): void
    {
        $envelope = SignatureEnvelopeMother::completed(2);
        $this->repository->add($envelope);

        $response = $this->createSUT()(new GetSignedDocumentsRequest(SignatureEnvelopeMother::downloadTokenFor($envelope, 2)));

        $this->assertSame($envelope, $response->envelope);
        $this->assertSame(2, $response->signer->position());
    }

    public function testUnknownTokenThrows(): void
    {
        $this->expectException(SignatureTokenInvalidException::class);

        $this->createSUT()(new GetSignedDocumentsRequest('unknown-token'));
    }

    public function testSigningTokenIsNotADownloadToken(): void
    {
        $envelope = SignatureEnvelopeMother::registered(1);
        $signingToken = SignatureEnvelopeMother::tokenFor($envelope);
        SignatureEnvelopeMother::signAll($envelope);
        SignatureEnvelopeMother::complete($envelope);
        $this->repository->add($envelope);

        $this->expectException(SignatureTokenInvalidException::class);

        $this->createSUT()(new GetSignedDocumentsRequest($signingToken));
    }

    private function createSUT(): GetSignedDocumentsService
    {
        return new GetSignedDocumentsService($this->repository, SignatureEnvelopeMother::APP_SECRET);
    }
}
