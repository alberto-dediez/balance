<?php

declare(strict_types=1);

namespace App\Tests\Unit\Security\Application\SignatureEnvelope\Expire;

use App\Security\Application\SignatureEnvelope\Expire\ExpireSignatureEnvelopesRequest;
use App\Security\Application\SignatureEnvelope\Expire\ExpireSignatureEnvelopesService;
use App\Security\Domain\Model\SignatureEnvelope\SignatureEnvelopeStatus;
use App\Security\Domain\Model\User\UserId;
use App\Shared\Domain\Event\DomainEventPublisher;
use App\Tests\Unit\Security\Domain\Model\SignatureEnvelope\SignatureEnvelopeMother;
use App\Tests\Unit\Security\Domain\Model\SignatureEnvelope\SignatureEnvelopeRepositoryMother;
use App\Tests\Unit\Security\Domain\Model\User\UserMother;
use PHPUnit\Framework\TestCase;

class ExpireSignatureEnvelopesServiceTest extends TestCase
{
    protected function setUp(): void
    {
        DomainEventPublisher::instance()->reset();
    }

    public function testExpiresActiveEnvelopesPastTheirDate(): void
    {
        $repository = SignatureEnvelopeRepositoryMother::inMemory();
        $pending = SignatureEnvelopeMother::registered(1);
        $partiallySigned = SignatureEnvelopeMother::withFirstSigned(2);
        $signed = SignatureEnvelopeMother::completed(1);
        $cancelled = SignatureEnvelopeMother::registered(1);
        $cancelled->cancel(UserId::generate());

        foreach ([$pending, $partiallySigned, $signed, $cancelled] as $envelope) {
            $repository->add($envelope);
        }

        $sut = new ExpireSignatureEnvelopesService($repository);

        $response = $sut(new ExpireSignatureEnvelopesRequest(new \DateTimeImmutable('+15 days')), UserMother::systemUser());

        $this->assertSame(2, $response->expired);
        $this->assertSame(SignatureEnvelopeStatus::Expired, $pending->status());
        $this->assertSame(SignatureEnvelopeStatus::Expired, $partiallySigned->status());
        $this->assertSame(SignatureEnvelopeStatus::Signed, $signed->status());
        $this->assertSame(SignatureEnvelopeStatus::Cancelled, $cancelled->status());
    }

    public function testDoesNothingBeforeTheDate(): void
    {
        $repository = SignatureEnvelopeRepositoryMother::inMemory();
        $repository->add(SignatureEnvelopeMother::registered(1));

        $response = (new ExpireSignatureEnvelopesService($repository))(new ExpireSignatureEnvelopesRequest(), UserMother::systemUser());

        $this->assertSame(0, $response->expired);
    }

    public function testIsHandled(): void
    {
        $this->assertTrue((new ExpireSignatureEnvelopesService(SignatureEnvelopeRepositoryMother::inMemory()))->isHandled(new ExpireSignatureEnvelopesRequest()));
    }
}
