<?php

declare(strict_types=1);

namespace App\Security\Domain\Model\SignatureEnvelope;

use App\Security\Domain\DomainEvent;
use App\Shared\Domain\Event\DomainEventId;
use App\Shared\Domain\Model\AggregateRootId;

final class SignatureEnvelopeTimestampFailed extends DomainEvent
{
    protected static string $eventName = 'signatureEnvelopeTimestampFailed';

    public function __construct(
        private SignatureEnvelopeId $signatureEnvelopeId,
        private ?int $signerPosition,
        private string $reason,
        ?DomainEventId $id = null,
        ?\DateTimeImmutable $occurredOn = null,
    ) {
        parent::__construct($id, $occurredOn);
    }

    public function signatureEnvelopeId(): SignatureEnvelopeId
    {
        return $this->signatureEnvelopeId;
    }

    public function signerPosition(): ?int
    {
        return $this->signerPosition;
    }

    public function reason(): string
    {
        return $this->reason;
    }

    public function aggregateRootId(): AggregateRootId
    {
        return $this->signatureEnvelopeId();
    }

    public function payload(): array
    {
        return [
            'signatureEnvelopeId' => (string) $this->signatureEnvelopeId,
            'signerPosition' => $this->signerPosition,
            'reason' => $this->reason,
        ];
    }

    public static function rebuildFromPayload(
        DomainEventId $id,
        \DateTimeImmutable $occurredOn,
        array $payload = [],
    ): static {
        return new SignatureEnvelopeTimestampFailed(
            signatureEnvelopeId: new SignatureEnvelopeId($payload['signatureEnvelopeId']),
            signerPosition: isset($payload['signerPosition']) ? (int) $payload['signerPosition'] : null,
            reason: $payload['reason'] ?? '',
            id: $id,
            occurredOn: $occurredOn,
        );
    }
}
