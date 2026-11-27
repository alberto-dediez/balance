<?php

declare(strict_types=1);

namespace App\Security\Domain\Model\SignatureEnvelope;

use App\Security\Domain\DomainEvent;
use App\Security\Domain\Model\User\UserId;
use App\Shared\Domain\Event\DomainEventId;
use App\Shared\Domain\Model\AggregateRootId;

final class SignatureEnvelopeCancelled extends DomainEvent
{
    protected static string $eventName = 'signatureEnvelopeCancelled';

    public function __construct(
        private SignatureEnvelopeId $signatureEnvelopeId,
        private UserId $cancelledBy,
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

    public function cancelledBy(): UserId
    {
        return $this->cancelledBy;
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
            'cancelledBy' => (string) $this->cancelledBy,
            'signedCount' => $this->signedCount,
        ];
    }

    public static function rebuildFromPayload(
        DomainEventId $id,
        \DateTimeImmutable $occurredOn,
        array $payload = [],
    ): static {
        return new SignatureEnvelopeCancelled(
            signatureEnvelopeId: new SignatureEnvelopeId($payload['signatureEnvelopeId']),
            cancelledBy: new UserId($payload['cancelledBy']),
            signedCount: (int) ($payload['signedCount'] ?? 0),
            id: $id,
            occurredOn: $occurredOn,
        );
    }
}
