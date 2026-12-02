<?php

declare(strict_types=1);

namespace App\Security\Domain\Model\SignatureEnvelope;

use App\Security\Domain\DomainEvent;
use App\Shared\Domain\Event\DomainEventId;
use App\Shared\Domain\Model\AggregateRootId;

final class SignatureEnvelopeViewed extends DomainEvent
{
    protected static string $eventName = 'signatureEnvelopeViewed';

    public function __construct(
        private SignatureEnvelopeId $signatureEnvelopeId,
        private int $signerPosition,
        private string $signerName,
        private string $ip = '',
        private string $userAgent = '',
        ?DomainEventId $id = null,
        ?\DateTimeImmutable $occurredOn = null,
    ) {
        parent::__construct($id, $occurredOn);
    }

    public function signatureEnvelopeId(): SignatureEnvelopeId
    {
        return $this->signatureEnvelopeId;
    }

    public function signerPosition(): int
    {
        return $this->signerPosition;
    }

    public function signerName(): string
    {
        return $this->signerName;
    }

    public function ip(): string
    {
        return $this->ip;
    }

    public function userAgent(): string
    {
        return $this->userAgent;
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
            'signerName' => $this->signerName,
            'ip' => $this->ip,
            'userAgent' => $this->userAgent,
        ];
    }

    public static function rebuildFromPayload(
        DomainEventId $id,
        \DateTimeImmutable $occurredOn,
        array $payload = [],
    ): static {
        return new SignatureEnvelopeViewed(
            signatureEnvelopeId: new SignatureEnvelopeId($payload['signatureEnvelopeId']),
            signerPosition: (int) $payload['signerPosition'],
            signerName: $payload['signerName'] ?? '',
            ip: $payload['ip'] ?? '',
            userAgent: $payload['userAgent'] ?? '',
            id: $id,
            occurredOn: $occurredOn,
        );
    }
}
