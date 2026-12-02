<?php

declare(strict_types=1);

namespace App\Tests\Unit\Security\Application\SignatureEnvelope\View;

use App\Security\Application\SignatureEnvelope\View\ViewSignatureEnvelopeRequest;
use App\Security\Application\SignatureEnvelope\View\ViewSignatureEnvelopeResponse;
use App\Security\Application\SignatureEnvelope\View\ViewSignatureEnvelopeService;
use App\Security\Domain\Model\SignatureEnvelope\EnvelopeSignerStatus;
use App\Security\Domain\Model\SignatureEnvelope\SignatureEnvelope;
use App\Security\Domain\Model\SignatureEnvelope\SignatureEnvelopeStatus;
use App\Security\Domain\Model\SignatureRequest\SignatureTokenInvalidException;
use App\Security\Domain\Model\User\UserId;
use App\Security\Infrastructure\Persistence\InMemory\Repository\InMemorySignatureEnvelopeRepository;
use App\Shared\Domain\Event\DomainEventPublisher;
use App\Tests\Unit\Security\Domain\Model\SignatureEnvelope\SignatureEnvelopeMother;
use App\Tests\Unit\Security\Domain\Model\SignatureEnvelope\SignatureEnvelopeRepositoryMother;
use PHPUnit\Framework\TestCase;

class ViewSignatureEnvelopeServiceTest extends TestCase
{
    private InMemorySignatureEnvelopeRepository $repository;

    protected function setUp(): void
    {
        DomainEventPublisher::instance()->reset();
        $this->repository = SignatureEnvelopeRepositoryMother::inMemory();
    }

    public function testRecordsTheView(): void
    {
        $envelope = $this->add(SignatureEnvelopeMother::registered(2));

        $response = $this->view(SignatureEnvelopeMother::tokenFor($envelope));

        $this->assertFalse($response->alreadySigned);
        $this->assertSame(1, $response->signer->position());
        $this->assertSame(SignatureEnvelopeStatus::Viewed, $envelope->status());
        $this->assertSame(EnvelopeSignerStatus::Viewed, $response->signer->status());
    }

    public function testUnknownTokenThrows(): void
    {
        $this->expectException(SignatureTokenInvalidException::class);

        $this->view('unknown-token');
    }

    public function testExpiredByDateThrows(): void
    {
        $envelope = $this->add(SignatureEnvelopeMother::registered(1));
        (new \ReflectionProperty(SignatureEnvelope::class, 'expiresAt'))->setValue($envelope, new \DateTimeImmutable('-1 day'));

        $this->expectException(SignatureTokenInvalidException::class);

        $this->view(SignatureEnvelopeMother::tokenFor($envelope));
    }

    public function testCancelledThrows(): void
    {
        $envelope = $this->add(SignatureEnvelopeMother::registered(1));
        $token = SignatureEnvelopeMother::tokenFor($envelope);
        $envelope->cancel(UserId::generate());

        $this->expectException(SignatureTokenInvalidException::class);

        $this->view($token);
    }

    public function testSignerWhoAlreadySignedGetsAlreadySigned(): void
    {
        $envelope = $this->add(SignatureEnvelopeMother::registered(2));
        $firstToken = SignatureEnvelopeMother::tokenFor($envelope);
        SignatureEnvelopeMother::signCurrent($envelope);

        $response = $this->view($firstToken);

        $this->assertTrue($response->alreadySigned);
        $this->assertSame(1, $response->signer->position());
    }

    private function view(string $token): ViewSignatureEnvelopeResponse
    {
        return (new ViewSignatureEnvelopeService($this->repository, SignatureEnvelopeMother::APP_SECRET))(
            new ViewSignatureEnvelopeRequest($token, SignatureEnvelopeMother::context()),
        );
    }

    private function add(SignatureEnvelope $envelope): SignatureEnvelope
    {
        $this->repository->add($envelope);

        return $envelope;
    }
}
