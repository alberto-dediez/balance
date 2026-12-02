<?php

declare(strict_types=1);

namespace App\Security\Domain\Model\SignatureEnvelope;

use App\Security\Domain\DomainEvent;
use App\Shared\Domain\Event\DomainEventId;
use App\Shared\Domain\Model\AggregateRootId;

final class SignatureEnvelopeOtpFailed extends DomainEvent
{
    protected static string $eventName = 'signatureEnvelopeOtpFailed';

    public function __construct(
        private SignatureEnvelopeId $signatureEnvelopeId,
        private int $signerPosition,
        private string $signerName,
        private int $attemptsLeft,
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

    public function attemptsLeft(): int
    {
        return $this->attemptsLeft;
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
            'attemptsLeft' => $this->attemptsLeft,
            'ip' => $this->ip,
        ];
    }

    public static function rebuildFromPayload(
        DomainEventId $id,
        \DateTimeImmutable $occurredOn,
        array $payload = [],
    ): static {
        return new SignatureEnvelopeOtpFailed(
            signatureEnvelopeId: new SignatureEnvelopeId($payload['signatureEnvelopeId']),
            signerPosition: (int) $payload['signerPosition'],
            signerName: $payload['signerName'] ?? '',
            attemptsLeft: (int) ($payload['attemptsLeft'] ?? 0),
            ip: $payload['ip'] ?? '',
            id: $id,
            occurredOn: $occurredOn,
        );
    }
}
