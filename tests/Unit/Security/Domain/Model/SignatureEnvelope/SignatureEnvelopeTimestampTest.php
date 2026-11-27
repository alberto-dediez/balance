<?php

declare(strict_types=1);

namespace App\Tests\Unit\Security\Domain\Model\SignatureEnvelope;

use App\Security\Domain\Model\SignatureEnvelope\EnvelopeEvidenceType;
use App\Security\Domain\Model\SignatureEnvelope\SignatureEnvelope;
use App\Security\Domain\Model\SignatureEnvelope\SignatureEnvelopeTimestamped;
use App\Security\Domain\Model\SignatureEnvelope\SignatureEnvelopeTimestampFailed;
use App\Security\Domain\Model\SignatureRequest\DocumentReference;
use App\Security\Domain\Model\SignatureRequest\Token;
use App\Shared\Domain\Event\DomainEventPublisher;
use App\Tests\Unit\Shared\Domain\Event\SpyDomainEventSubscriber;
use PHPUnit\Framework\TestCase;

class SignatureEnvelopeTimestampTest extends TestCase
{
    private SpyDomainEventSubscriber $spy;

    protected function setUp(): void
    {
        DomainEventPublisher::instance()->reset();
        $this->spy = new SpyDomainEventSubscriber();
    }

    public function testRecordTimestampOfASignature(): void
    {
        $envelope = SignatureEnvelopeMother::withFirstSigned(2);
        $sha = hash('sha256', 'tsr');

        $envelope->recordTimestamp(1, $sha);

        $this->assertSame($sha, $envelope->signerAt(1)?->timestampSha256());
        $this->assertNull($envelope->auditTrailTimestampSha256());
        $this->assertInstanceOf(SignatureEnvelopeTimestamped::class, $this->spy->lastEvent());
        $this->assertContains(EnvelopeEvidenceType::Timestamped, $this->evidenceTypes($envelope));
    }

    public function testRecordTimestampOfTheAuditTrail(): void
    {
        $envelope = SignatureEnvelopeMother::completed(1);
        $sha = hash('sha256', 'tsr');

        $envelope->recordTimestamp(null, $sha);

        $this->assertSame($sha, $envelope->auditTrailTimestampSha256());
        $this->assertNull($envelope->signerAt(1)?->timestampSha256());
    }

    public function testRecordTimestampFailureDoesNotStoreAnything(): void
    {
        $envelope = SignatureEnvelopeMother::withFirstSigned(2);

        $envelope->recordTimestampFailure(1, 'La autoridad no responde');

        $this->assertNull($envelope->signerAt(1)?->timestampSha256());
        $this->assertInstanceOf(SignatureEnvelopeTimestampFailed::class, $this->spy->lastEvent());
        $this->assertContains(EnvelopeEvidenceType::TimestampFailed, $this->evidenceTypes($envelope));
    }

    public function testCompleteWithoutADownloadTokenPerSignerThrows(): void
    {
        $envelope = SignatureEnvelopeMother::registered(2);
        SignatureEnvelopeMother::signAll($envelope);

        $this->expectException(\LogicException::class);

        $envelope->complete(
            new DocumentReference(sha256: hash('sha256', 'a'), size: 1, filename: 'audit-trail.pdf', path: '/tmp/audit-trail.pdf'),
            [1 => Token::generate(SignatureEnvelopeMother::APP_SECRET)],
            SignatureEnvelopeMother::APP_SECRET,
        );
    }

    public function testCompleteGrantsADownloadTokenToEverySigner(): void
    {
        $envelope = SignatureEnvelopeMother::completed(3);

        foreach ($envelope->signers() as $signer) {
            $this->assertNotNull($signer->downloadTokenHash());

            $hash = Token::hashFor(SignatureEnvelopeMother::downloadTokenFor($envelope, $signer->position()), SignatureEnvelopeMother::APP_SECRET);
            $this->assertSame($signer, $envelope->signerByDownloadTokenHash($hash));
        }
    }

    /** @return list<EnvelopeEvidenceType> */
    private function evidenceTypes(SignatureEnvelope $envelope): array
    {
        return array_map(static fn($evidence): EnvelopeEvidenceType => $evidence->type(), $envelope->evidences());
    }
}
