<?php

declare(strict_types=1);

namespace App\Security\Domain\Model\SignatureEnvelope;

use App\Security\Domain\DomainEvent;
use App\Shared\Domain\Event\DomainEventId;
use App\Shared\Domain\Model\AggregateRootId;

final class SignatureEnvelopeTimestamped extends DomainEvent
{
    protected static string $eventName = 'signatureEnvelopeTimestamped';

    public function __construct(
        private SignatureEnvelopeId $signatureEnvelopeId,
        private ?int $signerPosition,
        private string $tokenSha256,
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

    public function tokenSha256(): string
    {
        return $this->tokenSha256;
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
            'tokenSha256' => $this->tokenSha256,
        ];
    }

    public static function rebuildFromPayload(
        DomainEventId $id,
        \DateTimeImmutable $occurredOn,
        array $payload = [],
    ): static {
        return new SignatureEnvelopeTimestamped(
            signatureEnvelopeId: new SignatureEnvelopeId($payload['signatureEnvelopeId']),
            signerPosition: isset($payload['signerPosition']) ? (int) $payload['signerPosition'] : null,
            tokenSha256: $payload['tokenSha256'] ?? '',
            id: $id,
            occurredOn: $occurredOn,
        );
    }
}
