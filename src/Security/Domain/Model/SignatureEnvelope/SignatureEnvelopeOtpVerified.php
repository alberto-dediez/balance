<?php

declare(strict_types=1);

namespace App\Security\Domain\Model\SignatureEnvelope;

use App\Security\Domain\DomainEvent;
use App\Shared\Domain\Event\DomainEventId;
use App\Shared\Domain\Model\AggregateRootId;

final class SignatureEnvelopeOtpVerified extends DomainEvent
{
    protected static string $eventName = 'signatureEnvelopeOtpVerified';

    public function __construct(
        private SignatureEnvelopeId $signatureEnvelopeId,
        private int $signerPosition,
        private string $signerName,
        private \DateTimeImmutable $verifiedAt,
        private string $ip = '',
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

    public function verifiedAt(): \DateTimeImmutable
    {
        return $this->verifiedAt;
    }

    public function ip(): string
    {
        return $this->ip;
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
            'verifiedAt' => $this->verifiedAt->format(\DateTimeInterface::ATOM),
            'ip' => $this->ip,
        ];
    }

    public static function rebuildFromPayload(
        DomainEventId $id,
        \DateTimeImmutable $occurredOn,
        array $payload = [],
    ): static {
        return new SignatureEnvelopeOtpVerified(
            signatureEnvelopeId: new SignatureEnvelopeId($payload['signatureEnvelopeId']),
            signerPosition: (int) $payload['signerPosition'],
            signerName: $payload['signerName'] ?? '',
            verifiedAt: new \DateTimeImmutable($payload['verifiedAt']),
            ip: $payload['ip'] ?? '',
            id: $id,
            occurredOn: $occurredOn,
        );
    }
}
