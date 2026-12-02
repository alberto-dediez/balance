<?php

declare(strict_types=1);

namespace App\Security\Domain\Model\SignatureEnvelope;

use App\Security\Domain\DomainEvent;
use App\Security\Domain\Model\SignatureRequest\NotificationChannel;
use App\Security\Domain\Model\SignatureRequest\OtpChallenge;
use App\Shared\Domain\Event\DomainEventId;
use App\Shared\Domain\Model\AggregateRootId;

final class SignatureEnvelopeOtpRequested extends DomainEvent
{
    protected static string $eventName = 'signatureEnvelopeOtpRequested';

    public function __construct(
        private SignatureEnvelopeId $signatureEnvelopeId,
        private int $signerPosition,
        private string $signerName,
        private NotificationChannel $notificationChannel,
        private string $maskedDestination,
        private \DateTimeImmutable $expiresAt,
        private string $ip = '',
        private OtpChallenge $otpChallenge = new OtpChallenge(),
        private string $actualDestination = '',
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

    public function notificationChannel(): NotificationChannel
    {
        return $this->notificationChannel;
    }

    public function maskedDestination(): string
    {
        return $this->maskedDestination;
    }

    public function expiresAt(): \DateTimeImmutable
    {
        return $this->expiresAt;
    }

    public function ip(): string
    {
        return $this->ip;
    }

    public function otpChallenge(): OtpChallenge
    {
        return $this->otpChallenge;
    }

    public function actualDestination(): string
    {
        return $this->actualDestination;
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
            'notificationChannel' => $this->notificationChannel->value,
            'maskedDestination' => $this->maskedDestination,
            'expiresAt' => $this->expiresAt->format(\DateTimeInterface::ATOM),
            'ip' => $this->ip,
        ];
    }

    public static function rebuildFromPayload(
        DomainEventId $id,
        \DateTimeImmutable $occurredOn,
        array $payload = [],
    ): static {
        return new SignatureEnvelopeOtpRequested(
            signatureEnvelopeId: new SignatureEnvelopeId($payload['signatureEnvelopeId']),
            signerPosition: (int) $payload['signerPosition'],
            signerName: $payload['signerName'] ?? '',
            notificationChannel: NotificationChannel::tryFrom($payload['notificationChannel'] ?? '') ?? NotificationChannel::Email,
            maskedDestination: $payload['maskedDestination'] ?? '',
            expiresAt: new \DateTimeImmutable($payload['expiresAt']),
            ip: $payload['ip'] ?? '',
            id: $id,
            occurredOn: $occurredOn,
        );
    }
}
