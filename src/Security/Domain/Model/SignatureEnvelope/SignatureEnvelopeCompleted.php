<?php

declare(strict_types=1);

namespace App\Security\Domain\Model\SignatureEnvelope;

use App\Security\Domain\DomainEvent;
use App\Security\Domain\Model\SignatureRequest\DocumentReference;
use App\Security\Domain\Model\SignatureRequest\Signer;
use App\Security\Domain\Model\SignatureRequest\Token;
use App\Shared\Domain\Event\DomainEventId;
use App\Shared\Domain\Model\AggregateRootId;

final class SignatureEnvelopeCompleted extends DomainEvent
{
    protected static string $eventName = 'signatureEnvelopeCompleted';

    /** @param array<int, array{signer: Signer, token: Token}> $recipients */
    public function __construct(
        private SignatureEnvelopeId $signatureEnvelopeId,
        private \DateTimeImmutable $completedAt,
        private DocumentReference $auditTrail,
        private string $auditTrailSeal,
        private string $documentFilename = '',
        private array $recipients = [],
        ?DomainEventId $id = null,
        ?\DateTimeImmutable $occurredOn = null,
    ) {
        parent::__construct($id, $occurredOn);
    }

    public function signatureEnvelopeId(): SignatureEnvelopeId
    {
        return $this->signatureEnvelopeId;
    }

    public function completedAt(): \DateTimeImmutable
    {
        return $this->completedAt;
    }

    public function auditTrail(): DocumentReference
    {
        return $this->auditTrail;
    }

    public function auditTrailSeal(): string
    {
        return $this->auditTrailSeal;
    }

    public function documentFilename(): string
    {
        return $this->documentFilename;
    }

    /** @return array<int, array{signer: Signer, token: Token}> */
    public function recipients(): array
    {
        return $this->recipients;
    }

    public function aggregateRootId(): AggregateRootId
    {
        return $this->signatureEnvelopeId();
    }

    public function payload(): array
    {
        return [
            'signatureEnvelopeId' => (string) $this->signatureEnvelopeId,
            'completedAt' => $this->completedAt->format(\DateTimeInterface::ATOM),
            'auditTrailSha256' => $this->auditTrail->sha256(),
            'auditTrailSize' => $this->auditTrail->size(),
            'auditTrailFilename' => $this->auditTrail->filename(),
            'auditTrailPath' => $this->auditTrail->path(),
            'auditTrailSeal' => $this->auditTrailSeal,
        ];
    }

    public static function rebuildFromPayload(
        DomainEventId $id,
        \DateTimeImmutable $occurredOn,
        array $payload = [],
    ): static {
        return new SignatureEnvelopeCompleted(
            signatureEnvelopeId: new SignatureEnvelopeId($payload['signatureEnvelopeId']),
            completedAt: new \DateTimeImmutable($payload['completedAt']),
            auditTrail: new DocumentReference(
                sha256: $payload['auditTrailSha256'] ?? null,
                size: $payload['auditTrailSize'] ?? null,
                filename: $payload['auditTrailFilename'] ?? null,
                path: $payload['auditTrailPath'] ?? null,
            ),
            auditTrailSeal: $payload['auditTrailSeal'] ?? '',
            id: $id,
            occurredOn: $occurredOn,
        );
    }
}
