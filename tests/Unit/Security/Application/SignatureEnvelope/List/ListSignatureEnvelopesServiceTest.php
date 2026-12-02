<?php

declare(strict_types=1);

namespace App\Tests\Unit\Security\Application\SignatureEnvelope\List;

use App\Security\Application\SignatureEnvelope\List\ListSignatureEnvelopesRequest;
use App\Security\Application\SignatureEnvelope\List\ListSignatureEnvelopesService;
use App\Security\Application\SignatureEnvelope\SignatureEnvelopeAuthorizer;
use App\Security\Application\UnauthorizedActionException;
use App\Security\Domain\Model\SignatureEnvelope\SignatureEnvelopeStatus;
use App\Shared\Domain\Event\DomainEventPublisher;
use App\Tests\Unit\Security\Domain\Model\SignatureEnvelope\SignatureEnvelopeMother;
use App\Tests\Unit\Security\Domain\Model\SignatureEnvelope\SignatureEnvelopeRepositoryMother;
use App\Tests\Unit\Security\Domain\Model\User\UserMother;
use PHPUnit\Framework\TestCase;

class ListSignatureEnvelopesServiceTest extends TestCase
{
    protected function setUp(): void
    {
        DomainEventPublisher::instance()->reset();
    }

    public function testListsEnvelopesFilteredByStatus(): void
    {
        $repository = SignatureEnvelopeRepositoryMother::inMemory();
        $repository->add(SignatureEnvelopeMother::registered(2));
        $repository->add(SignatureEnvelopeMother::withFirstSigned(2));
        $repository->add(SignatureEnvelopeMother::completed(1));

        $sut = new ListSignatureEnvelopesService($repository, new SignatureEnvelopeAuthorizer());

        $all = $sut(new ListSignatureEnvelopesRequest(), UserMother::adminUser());
        $this->assertSame(3, $all->totalResults);
        $this->assertCount(3, $all->signatureEnvelopes);

        $partial = $sut(new ListSignatureEnvelopesRequest(status: SignatureEnvelopeStatus::PartiallySigned), UserMother::adminUser());
        $this->assertSame(1, $partial->totalResults);
    }

    public function testNormalUserCannotList(): void
    {
        $sut = new ListSignatureEnvelopesService(SignatureEnvelopeRepositoryMother::inMemory(), new SignatureEnvelopeAuthorizer());

        $this->expectException(UnauthorizedActionException::class);

        $sut(new ListSignatureEnvelopesRequest(), UserMother::registeredUser());
    }
}
