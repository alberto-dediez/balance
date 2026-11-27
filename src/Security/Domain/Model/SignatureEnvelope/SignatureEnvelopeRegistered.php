<?php

declare(strict_types=1);

namespace App\Security\Domain\Model\SignatureEnvelope;

use App\Security\Domain\DomainEvent;
use App\Security\Domain\Model\Account\AccountId;
use App\Security\Domain\Model\SignatureRequest\DocumentReference;
use App\Security\Domain\Model\SignatureRequest\NotificationChannel;
use App\Security\Domain\Model\SignatureRequest\Signer;
use App\Security\Domain\Model\User\UserId;
use App\Shared\Domain\Event\DomainEventId;
use App\Shared\Domain\Model\AggregateRootId;
use App\Shared\Domain\Model\Locale\Locale;

final class SignatureEnvelopeRegistered extends DomainEvent
{
    protected static string $eventName = 'signatureEnvelopeRegistered';

    /** @param list<Signer> $signers */
    public function __construct(
        private SignatureEnvelopeId $signatureEnvelopeId,
        private DocumentReference $documentToSign,
        private array $signers,
        private \DateTimeImmutable $expiresAt,
        private ?AccountId $accountId = null,
        private bool $otpRequired = true,
        private ?UserId $requestedBy = null,
        ?DomainEventId $id = null,
        ?\DateTimeImmutable $occurredOn = null,
    ) {
        parent::__construct($id, $occurredOn);
    }

    public function signatureEnvelopeId(): SignatureEnvelopeId
    {
        return $this->signatureEnvelopeId;
    }

    public function documentToSign(): DocumentReference
    {
        return $this->documentToSign;
    }

    /** @return list<Signer> */
    public function signers(): array
    {
        return $this->signers;
    }

    public function expiresAt(): \DateTimeImmutable
    {
        return $this->expiresAt;
    }

    public function accountId(): ?AccountId
    {
        return $this->accountId;
    }

    public function otpRequired(): bool
    {
        return $this->otpRequired;
    }

    public function requestedBy(): ?UserId
    {
        return $this->requestedBy;
    }

    public function aggregateRootId(): AggregateRootId
    {
        return $this->signatureEnvelopeId();
    }

    public function payload(): array
    {
        $signers = [];

        foreach ($this->signers as $index => $signer) {
            $signers[] = [
                'position' => $index + 1,
                'name' => $signer->name(),
                'locale' => $signer->locale()->value,
                'email' => $signer->email(),
                'phone' => $signer->phone(),
                'notificationChannel' => $signer->notificationChannel()->value,
            ];
        }

        return [
            'signatureEnvelopeId' => (string) $this->signatureEnvelopeId,
            'accountId' => null !== $this->accountId ? (string) $this->accountId : null,
            'requestedBy' => null !== $this->requestedBy ? (string) $this->requestedBy : null,
            'otpRequired' => $this->otpRequired,
            'expiresAt' => $this->expiresAt->format(\DateTimeInterface::ATOM),
            'documentSha256' => $this->documentToSign->sha256(),
            'documentSize' => $this->documentToSign->size(),
            'documentFilename' => $this->documentToSign->filename(),
            'documentPath' => $this->documentToSign->path(),
            'signersCount' => count($this->signers),
            'signers' => $signers,
        ];
    }

    public static function rebuildFromPayload(
        DomainEventId $id,
        \DateTimeImmutable $occurredOn,
        array $payload = [],
    ): static {
        $signers = [];

        foreach ($payload['signers'] ?? [] as $data) {
            $signers[] = new Signer(
                name: $data['name'] ?? '',
                locale: Locale::tryFrom($data['locale'] ?? '') ?? Locale::Spanish,
                email: $data['email'] ?? null,
                phone: $data['phone'] ?? null,
                notificationChannel: NotificationChannel::tryFrom($data['notificationChannel'] ?? '') ?? NotificationChannel::Email,
            );
        }

        return new SignatureEnvelopeRegistered(
            signatureEnvelopeId: new SignatureEnvelopeId($payload['signatureEnvelopeId']),
            documentToSign: new DocumentReference(
                sha256: $payload['documentSha256'] ?? null,
                size: $payload['documentSize'] ?? null,
                filename: $payload['documentFilename'] ?? null,
                path: $payload['documentPath'] ?? null,
            ),
            signers: $signers,
            expiresAt: new \DateTimeImmutable($payload['expiresAt']),
            accountId: isset($payload['accountId']) ? new AccountId($payload['accountId']) : null,
            otpRequired: $payload['otpRequired'] ?? true,
            requestedBy: isset($payload['requestedBy']) ? new UserId($payload['requestedBy']) : null,
            id: $id,
            occurredOn: $occurredOn,
        );
    }
}
