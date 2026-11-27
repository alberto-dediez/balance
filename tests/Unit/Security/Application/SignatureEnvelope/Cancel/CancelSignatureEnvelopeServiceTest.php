<?php

declare(strict_types=1);

namespace App\Tests\Unit\Security\Application\SignatureEnvelope\Cancel;

use App\Security\Application\SignatureEnvelope\Cancel\CancelSignatureEnvelopeRequest;
use App\Security\Application\SignatureEnvelope\Cancel\CancelSignatureEnvelopeService;
use App\Security\Application\SignatureEnvelope\SignatureEnvelopeAuthorizer;
use App\Security\Application\UnauthorizedActionException;
use App\Security\Domain\Model\SignatureEnvelope\SignatureEnvelopeCancelled;
use App\Security\Domain\Model\SignatureEnvelope\SignatureEnvelopeId;
use App\Security\Domain\Model\SignatureEnvelope\SignatureEnvelopeStatus;
use App\Shared\Domain\Event\DomainEventPublisher;
use App\Tests\Unit\Security\Domain\Model\SignatureEnvelope\SignatureEnvelopeMother;
use App\Tests\Unit\Security\Domain\Model\SignatureEnvelope\SignatureEnvelopeRepositoryMother;
use App\Tests\Unit\Security\Domain\Model\User\UserMother;
use App\Tests\Unit\Shared\Domain\Event\SpyDomainEventSubscriber;
use PHPUnit\Framework\TestCase;

class CancelSignatureEnvelopeServiceTest extends TestCase
{
    private SpyDomainEventSubscriber $spy;

    protected function setUp(): void
    {
        DomainEventPublisher::instance()->reset();
        $this->spy = new SpyDomainEventSubscriber();
    }

    public function testCancelsTheEnvelope(): void
    {
        $repository = SignatureEnvelopeRepositoryMother::inMemory();
        $envelope = SignatureEnvelopeMother::withFirstSigned(2);
        $repository->add($envelope);
        $admin = UserMother::adminUser();

        $response = (new CancelSignatureEnvelopeService($repository, new SignatureEnvelopeAuthorizer()))(new CancelSignatureEnvelopeRequest($envelope->id()), $admin);

        $this->assertEquals($envelope->id(), $response->signatureEnvelopeId);
        $this->assertSame(SignatureEnvelopeStatus::Cancelled, $repository->find($envelope->id())?->status());
        $this->assertEquals($admin->id(), $envelope->cancelledBy());
        $this->assertInstanceOf(SignatureEnvelopeCancelled::class, $this->spy->lastEvent());
    }

    public function testUnauthorizedUserThrows(): void
    {
        $repository = SignatureEnvelopeRepositoryMother::inMemory();
        $envelope = SignatureEnvelopeMother::registered();
        $repository->add($envelope);

        $this->expectException(UnauthorizedActionException::class);

        (new CancelSignatureEnvelopeService($repository, new SignatureEnvelopeAuthorizer()))(new CancelSignatureEnvelopeRequest($envelope->id()), UserMother::ownerUser());
    }

    public function testNotFoundThrows(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        (new CancelSignatureEnvelopeService(SignatureEnvelopeRepositoryMother::inMemory(), new SignatureEnvelopeAuthorizer()))(new CancelSignatureEnvelopeRequest(SignatureEnvelopeId::generate()), UserMother::adminUser());
    }

    public function testIsHandled(): void
    {
        $sut = new CancelSignatureEnvelopeService(SignatureEnvelopeRepositoryMother::inMemory(), new SignatureEnvelopeAuthorizer());

        $this->assertTrue($sut->isHandled(new CancelSignatureEnvelopeRequest(SignatureEnvelopeId::generate())));
    }
}
