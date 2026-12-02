<?php

declare(strict_types=1);

namespace App\Security\Domain\Model\SignatureEnvelope;

use App\Security\Domain\DomainEvent;
use App\Shared\Domain\Event\DomainEventId;
use App\Shared\Domain\Model\AggregateRootId;

final class SignatureEnvelopeExpired extends DomainEvent
{
    protected static string $eventName = 'signatureEnvelopeExpired';

    public function __construct(
        private SignatureEnvelopeId $signatureEnvelopeId,
        private int $signedCount,
        ?DomainEventId $id = null,
        ?\DateTimeImmutable $occurredOn = null,
    ) {
        parent::__construct($id, $occurredOn);
    }

    public function signatureEnvelopeId(): SignatureEnvelopeId
    {
        return $this->signatureEnvelopeId;
    }

    public function signedCount(): int
    {
        return $this->signedCount;
    }

    public function aggregateRootId(): AggregateRootId
    {
        return $this->signatureEnvelopeId();
    }

    public function payload(): array
    {
        return [
            'signatureEnvelopeId' => (string) $this->signatureEnvelopeId,
            'signedCount' => $this->signedCount,
        ];
    }

    public static function rebuildFromPayload(
        DomainEventId $id,
        \DateTimeImmutable $occurredOn,
        array $payload = [],
    ): static {
        return new SignatureEnvelopeExpired(
            signatureEnvelopeId: new SignatureEnvelopeId($payload['signatureEnvelopeId']),
            signedCount: (int) ($payload['signedCount'] ?? 0),
            id: $id,
            occurredOn: $occurredOn,
        );
    }
}
