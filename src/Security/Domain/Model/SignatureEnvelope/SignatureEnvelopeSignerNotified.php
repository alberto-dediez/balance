<?php

declare(strict_types=1);

namespace App\Security\Domain\Model\SignatureEnvelope;

use App\Security\Domain\DomainEvent;
use App\Security\Domain\Model\SignatureRequest\NotificationChannel;
use App\Security\Domain\Model\SignatureRequest\Signer;
use App\Security\Domain\Model\SignatureRequest\Token;
use App\Shared\Domain\Event\DomainEventId;
use App\Shared\Domain\Model\AggregateRootId;
use App\Shared\Domain\Model\Locale\Locale;

final class SignatureEnvelopeSignerNotified extends DomainEvent
{
    protected static string $eventName = 'signatureEnvelopeSignerNotified';

    public function __construct(
        private SignatureEnvelopeId $signatureEnvelopeId,
        private int $signerPosition,
        private Signer $signer,
        private Token $token,
        private \DateTimeImmutable $expiresAt,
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

    public function signer(): Signer
    {
        return $this->signer;
    }

    public function token(): Token
    {
        return $this->token;
    }

    public function expiresAt(): \DateTimeImmutable
    {
        return $this->expiresAt;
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
            'signerName' => $this->signer->name(),
            'signerLocale' => $this->signer->locale()->value,
            'signerEmail' => $this->signer->email(),
            'signerPhone' => $this->signer->phone(),
            'signerNotificationChannel' => $this->signer->notificationChannel()->value,
            'tokenHash' => $this->token->hash(),
            'expiresAt' => $this->expiresAt->format(\DateTimeInterface::ATOM),
        ];
    }

    public static function rebuildFromPayload(
        DomainEventId $id,
        \DateTimeImmutable $occurredOn,
        array $payload = [],
    ): static {
        return new SignatureEnvelopeSignerNotified(
            signatureEnvelopeId: new SignatureEnvelopeId($payload['signatureEnvelopeId']),
            signerPosition: (int) $payload['signerPosition'],
            signer: new Signer(
                name: $payload['signerName'] ?? '',
                locale: Locale::tryFrom($payload['signerLocale'] ?? '') ?? Locale::Spanish,
                email: $payload['signerEmail'] ?? null,
                phone: $payload['signerPhone'] ?? null,
                notificationChannel: NotificationChannel::tryFrom($payload['signerNotificationChannel'] ?? '') ?? NotificationChannel::Email,
            ),
            token: new Token(hash: $payload['tokenHash'] ?? ''),
            expiresAt: new \DateTimeImmutable($payload['expiresAt']),
            id: $id,
            occurredOn: $occurredOn,
        );
    }
}
